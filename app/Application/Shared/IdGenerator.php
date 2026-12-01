<?php

namespace App\Application\Shared;

interface IdGenerator
{
    public function generate(): string;
}
