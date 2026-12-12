<?php

namespace App\Tests;

use App\Entity\Lieu;
use App\Entity\Personnage;
use Doctrine\Common\Collections\ArrayCollection;

trait EntityFactoryTrait
{
    private function entity(string $class, array $properties, ?object $entity = null): object
    {
        $entity = $entity ?? new $class();

        foreach ($properties as $name => $value) {
            $property = new \ReflectionProperty($class, $name);
            $property->setAccessible(true);
            $property->setValue($entity, $value);
        }

        return $entity;
    }

    private function character(int $id): Personnage
    {
        return $this->entity(Personnage::class, ['id' => $id]);
    }

    private function newCharacter(): Personnage
    {
        return $this->entity(Personnage::class, ['participations' => new ArrayCollection()]);
    }

    private function location(int $id, ?int $access = null): Lieu
    {
        $location = $this->entity(Lieu::class, ['id' => $id]);

        return $access === null ? $location : $location->setAccess($access);
    }
}
