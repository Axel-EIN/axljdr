<?php

namespace App\Controller;

use App\Repository\LibraryRepository;
use App\Service\XpRanker;
use App\Service\CurrentPlayer;
use App\Service\Locator;
use App\Service\NewsFeed;
use App\Service\Visibility;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class NewsController extends AbstractController
{
    private const THUMBNAILS = 8;

    private const PARTICIPATIONS = 2;

    private const PREVIOUS_SESSIONS = 3;

    private const DISCOVERY_MARGIN = 2;

    private const DISCOVERIES = [
        ['title' => 'Personnages', 'empty' => 'Aucun personnage découvert', 'variant' => 'portrait', 'key' => 'character', 'max' => 4],
        ['title' => 'Lieux', 'empty' => 'Aucun lieu découvert', 'variant' => 'icon', 'key' => 'location', 'max' => 3],
        ['title' => 'Objets', 'empty' => 'Aucun objet découvert', 'variant' => 'rule', 'field' => 'icon', 'key' => 'object', 'max' => 3],
    ];

    private const GROUPS = [
        ['title' => 'Personnages', 'icon' => 'fa-users', 'image' => '/assets/rubriques/characters.jpg', 'variant' => 'portrait', 'gap' => '1rem',
            'link' => ['label' => 'Tous les personnages', 'route' => 'characters'], 'characters' => true],
        ['title' => 'Lieux', 'icon' => 'fa-vihara', 'image' => '/assets/rubriques/world.jpg', 'variant' => 'icon', 'max' => 6, 'gap' => '1rem',
            'link' => ['label' => 'Tous les lieux', 'route' => 'world', 'params' => ['_fragment' => 'location']], 'keys' => ['location']],
        ['title' => 'Factions', 'icon' => 'fa-flag', 'library_image' => 'object', 'variant' => 'rule', 'columns' => 6, 'gap' => '1rem',
            'perRow' => ['tablet' => 3, 'mobile' => 3],
            'link' => ['segments' => [
                'Tous les :',
                ['label' => 'Factions', 'route' => 'world', 'params' => ['_fragment' => 'clan']],
                '|',
                ['label' => 'Écoles', 'route' => 'rules', 'params' => ['_fragment' => 'class']],
            ]],
            'sections' => [
            'factions' => ['max' => 3, 'variant' => 'emblem', 'keys' => ['clan']],
            'schools' => ['max' => 6, 'share' => 'factions', 'keys' => ['dojo']],
        ]],
        ['title' => 'Articles', 'icon' => 'fa-readme', 'icon_style' => 'fa-brands', 'image' => '/assets/rubriques/rules.jpg', 'variant' => 'rule', 'gap' => '1rem',
            'link' => ['segments' => [
                'Tous les :',
                ['label' => 'Lore', 'route' => 'world', 'params' => ['_fragment' => 'lore']],
                '|',
                ['label' => 'Règles', 'route' => 'rules', 'params' => ['_fragment' => 'rule']],
            ]],
            'sections' => [
            'articles' => ['max' => 6, 'perRow' => ['tablet' => 3, 'mobile' => 3], 'newest' => true, 'pools' => [
                'lore' => ['keys' => ['lore'], 'quota' => 2],
                'archive' => ['keys' => ['archive'], 'quota' => 1],
                'base' => ['keys' => ['rule'], 'criteria' => ['base' => true], 'quota' => 2],
                'annex' => ['keys' => ['rule'], 'criteria' => ['base' => false], 'quota' => 1],
            ]],
        ]],
        ['title' => 'Bibliothèques', 'icon' => 'fa-book', 'library_image' => 'spell', 'variant' => 'rule',
            'link' => ['label' => 'Toutes les bibliothèques', 'route' => 'rules', 'params' => ['_fragment' => 'library']],
            'sections' => [
            'library' => ['max' => 7, 'perRow' => ['tablet' => 4, 'mobile' => 4], 'newest' => true, 'pools' => [
                'magic' => ['keys' => ['spell'], 'criteria' => ['categorie' => 'MAGIE'], 'quota' => 1],
                'kiho' => ['keys' => ['spell'], 'criteria' => ['categorie' => 'KIHO'], 'quota' => 1],
                'tattoo' => ['keys' => ['spell'], 'criteria' => ['categorie' => 'TATOUAGE'], 'quota' => 1],
                'maho' => ['keys' => ['spell'], 'criteria' => ['categorie' => 'MAHO'], 'quota' => 1],
                'skill' => ['keys' => ['skill'], 'quota' => 1],
                'advantage' => ['keys' => ['advantage'], 'quota' => 1],
                'object' => ['keys' => ['object'], 'quota' => 1],
            ]],
        ]],
    ];

    /**
     * @Route("/", name="news")
     */
    public function index(NewsFeed $newsFeed, XpRanker $xpRanker, CurrentPlayer $currentPlayer, Visibility $visibility, Locator $locator, LibraryRepository $libraryRepository): Response
    {
        $myCharacters = $currentPlayer->characterIds();
        $myCharacter = $currentPlayer->navigatingCharacter();

        $participations = $newsFeed->lastParticipations(self::PARTICIPATIONS);
        $map = $locator->map($participations === [] ? null : $myCharacter, true);
        $episodes = $newsFeed->lastEpisodes(1 + self::PREVIOUS_SESSIONS);
        $lastEpisode = $episodes[0] ?? null;
        $previousEpisodes = array_slice($episodes, 1);

        $participationsXp = [];
        foreach ($participations as $participation) {
            $participationsXp[$participation->getId()] = $xpRanker->characterEpisodeTotal(
                $participation->getScene()->getEpisodeParent(),
                $participation->getPersonnage()->getId()
            );
        }

        $sections = [
            ['entity' => 'story', 'titleLight' => 'La ', 'titleStrong' => 'Dernière Séance'],
            ['entity' => 'news', 'titleLight' => 'Les ', 'titleStrong' => 'Nouveautés'],
        ];

        $groups = $this->groups($newsFeed, $libraryRepository);

        $mySummary = null;
        $discoveries = [];
        if ($myCharacter !== null) {
            $mySummary = [
                'maxHp' => $myCharacter->getFichePersonnage()?->getPvMax(),
                'rank' => $xpRanker->rank($xpRanker->total($myCharacter)),
            ];

            foreach (self::DISCOVERIES as $discovery) {
                $elements = $newsFeed->lastDiscovered($discovery['key'], $discovery['max'] * self::DISCOVERY_MARGIN);
                $discoveries[] = $discovery + ['elements' => array_slice($visibility->listedOnly($elements), 0, $discovery['max'])];
            }
        }

        return $this->render('news/index.html.twig', [
            'last_episode' => $lastEpisode,
            'ranking' => $lastEpisode === null ? false : $xpRanker->rankEpisodeCharacters($lastEpisode),
            'session_locations' => $lastEpisode === null ? [] : $newsFeed->episodeLocations($lastEpisode),
            'session_characters' => $lastEpisode === null ? [] : $newsFeed->episodeCharacters($lastEpisode),
            'session_objects' => $lastEpisode === null ? [] : $newsFeed->episodeObjects($lastEpisode),
            'session_previous' => $previousEpisodes,
            'previous_players' => array_combine(
                array_map(fn ($episode) => $episode->getId(), $previousEpisodes),
                array_map(fn ($episode) => $xpRanker->rankEpisodeCharacters($episode) ?: [], $previousEpisodes)
            ),
            'my_characters' => $myCharacters,
            'my_character' => $myCharacter,
            'my_summary' => $mySummary,
            'my_participations' => $participations,
            'general_ranking' => $myCharacter === null ? $newsFeed->generalRanking() : [],
            'discoveries' => $discoveries,
            'participations_xp' => $participationsXp,
            'groups' => $groups,
            'sections' => $sections,
            'header_classname' => 'news',
            'header_up' => 'Accueil',
            'header_title_class' => 'large-small-word',
            'header_down' => 'Bienvenue à Rokugan',
            'category' => 'news',
        ] + $map);
    }

    private function groups(NewsFeed $newsFeed, LibraryRepository $libraryRepository): array
    {
        $groups = [];

        foreach (self::GROUPS as $group) {
            if (isset($group['library_image'])) {
                $group['image'] = $libraryRepository->findOneBy(['entity' => $group['library_image'], 'base' => true])?->getImage();
            }

            if (isset($group['sections'])) {
                $sections = $this->groupSections($newsFeed, $group['sections']);
            } else {
                $max = $group['max'] ?? self::THUMBNAILS;
                $elements = ($group['characters'] ?? false)
                    ? $newsFeed->freshPlayersThenOthers($max)
                    : $newsFeed->latestAmong($group['keys'], $max, $group['criteria'] ?? []);

                $sections = $elements === [] ? [] : [['max' => $max, 'elements' => $elements]];
            }

            $sections = array_map(fn ($section) => ['perRow' => $this->perRow($section['max'], $section['perRow'] ?? $group['perRow'] ?? [])] + $section, $sections);

            if (!empty($sections)) {
                $group['columns'] ??= array_sum(array_column($sections, 'max'));
                $groups[] = ['sections' => $sections] + $group;
            }
        }

        return $groups;
    }

    private function perRow(int $max, array $perRow): array
    {
        $half = (int) ceil($max / 2);

        return ['desktop' => $max] + $perRow + ['tablet' => $half, 'mobile' => $half];
    }

    private function groupSections(NewsFeed $newsFeed, array $sections): array
    {
        $order = $sections;
        uasort($order, fn ($a, $b) => isset($a['share']) <=> isset($b['share']));

        foreach (array_keys($order) as $key) {
            $section = $sections[$key];
            if (isset($section['share'])) {
                $shared = count($sections[$section['share']]['elements']);
                $sections[$section['share']]['max'] = $shared;
                $section['max'] -= $shared;
            }

            $pools = [];
            foreach ($section['pools'] ?? [$section] as $name => $pool) {
                $pools[$name] = $newsFeed->latestAmong($pool['keys'], $section['max'], $pool['criteria'] ?? []);
            }

            $section['elements'] = $this->sectionElements($newsFeed, $section, $pools);
            $sections[$key] = $section;
        }

        return array_values(array_filter($sections, fn ($section) => !empty($section['elements'])));
    }

    private function sectionElements(NewsFeed $newsFeed, array $section, array $pools): array
    {
        if ($section['max'] <= 0) {
            return [];
        }

        $taken = [];
        $total = 0;
        foreach ($pools as $name => $list) {
            $taken[$name] = min($section['pools'][$name]['quota'] ?? 0, count($list), $section['max'] - $total);
            $total += $taken[$name];
        }

        do {
            $added = false;
            foreach ($pools as $name => $list) {
                if ($total < $section['max'] && $taken[$name] < count($list)) {
                    $taken[$name]++;
                    $total++;
                    $added = true;
                }
            }
        } while ($added);

        $elements = [];
        foreach ($pools as $name => $list) {
            $elements = array_merge($elements, array_slice($list, 0, $taken[$name]));
        }

        return ($section['newest'] ?? false) ? $newsFeed->newestFirst($elements) : $elements;
    }
}
