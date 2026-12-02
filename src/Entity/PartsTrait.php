<?php

namespace App\Entity;

trait PartsTrait
{
    public function getPartCount(): int
    {
        return static::PART_COUNT;
    }

    public function hasParts(): bool
    {
        for ($i = 1; $i <= static::PART_COUNT; $i++) {
            $partie = 'part' . $i;

            if (property_exists($this, $partie) && !empty($this->$partie)) {
                return true;
            }
        }

        return false;
    }
}
