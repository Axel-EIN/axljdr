<?php

namespace App\Service;

use App\Entity\Lieu;
use App\Entity\PlanMarker;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class Exploration
{
    private const PLANS = [PlanMarker::SURROUNDINGS, PlanMarker::EXTERIOR, PlanMarker::INTERIOR];

    private const INHERITED_PLANS = [PlanMarker::INTERIOR, PlanMarker::EXTERIOR, PlanMarker::SURROUNDINGS];

    private $visibility;
    private $urlGenerator;

    public function __construct(Visibility $visibility, UrlGeneratorInterface $urlGenerator)
    {
        $this->visibility = $visibility;
        $this->urlGenerator = $urlGenerator;
    }

    public function levels(Lieu $location): array
    {
        $levels = [];

        foreach (self::PLANS as $plan) {
            $inherited = $plan === PlanMarker::SURROUNDINGS ? $this->inheritedSurroundings($location) : null;
            if ($inherited === null && !$location->hasLevel($plan)) {
                continue;
            }

            $owner = $inherited ? $inherited->getLocation() : $location;
            $shown = $inherited ? $inherited->getPlan() : $plan;
            $spot = $inherited ?? $this->markerTo($location, $location, $plan);
            $markers = $this->shownMarkers($owner, $shown);

            $levels[] = [
                'key' => $plan,
                'label' => PlanMarker::PLANS[$plan],
                'image' => $owner->getMapOf($shown),
                'fit' => $owner->isFitOf($shown),
                'zoomable' => $owner->isZoomableOf($shown),
                'markers' => $markers,
                'fog' => $this->hasFog($plan, $markers),
                'source' => $owner->getId() . '-' . $shown,
                'inherited' => $inherited !== null,
                'spot' => $spot ? ['x' => $spot->getX(), 'y' => $spot->getY()] : null,
            ];
        }

        return $levels;
    }

    public function isExplorable(Lieu $location): bool
    {
        return $this->levels($location) !== [];
    }

    public function inheritedSurroundings(Lieu $location): ?PlanMarker
    {
        $parent = $location->getParent();
        if (!empty($location->getSurroundingsMap()) || $parent === null || !$this->visibility->isReadable($parent)) {
            return null;
        }

        foreach (self::INHERITED_PLANS as $plan) {
            $marker = empty($parent->getMapOf($plan)) ? null : $this->markerTo($parent, $location, $plan);
            if ($marker !== null) {
                return $marker;
            }
        }

        return null;
    }

    private function shownMarkers(Lieu $owner, string $plan): array
    {
        return array_values(array_filter($owner->getMarkersOf($plan), [$this->visibility, 'isMarkerShown']));
    }

    private function hasFog(string $plan, array $markers): bool
    {
        return $plan === PlanMarker::SURROUNDINGS && array_filter($markers, fn (PlanMarker $marker) => !$marker->isGmOnly()) !== [];
    }

    private function markerTo(Lieu $owner, Lieu $target, string $plan): ?PlanMarker
    {
        foreach ($this->shownMarkers($owner, $plan) as $marker) {
            if ($marker->getTarget() === $target && $marker->getX() !== null && $marker->getY() !== null) {
                return $marker;
            }
        }

        return null;
    }

    public function ancestors(Lieu $location): array
    {
        return array_reverse(array_values(array_filter(
            $location->getAncestors(),
            fn (Lieu $ancestor) => $this->visibility->isListed($ancestor)
        )));
    }

    public function trail(Lieu $location): array
    {
        return array_map(function (Lieu $ancestor) {
            $readable = $this->visibility->isReadable($ancestor);

            return [
                'id' => $ancestor->getId(),
                'name' => $ancestor->getNom(),
                'url' => $readable ? $this->urlGenerator->generate('world_location', ['id' => $ancestor->getId()]) : null,
                'explorable' => $readable && $this->isExplorable($ancestor),
            ];
        }, $this->ancestors($location));
    }
}
