<?php

namespace App\Enums;

interface Toned
{
    public function label(): string;

    public function tone(): Tone;
}
