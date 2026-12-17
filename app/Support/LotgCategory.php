<?php

namespace App\Support;

enum LotgCategory: string
{
    case Football = 'football';
    case Futsal = 'futsal';

    public static function current(): self
    {
        $routeName = request()->route()?->getName() ?? '';

        return self::tryFrom(explode('.', $routeName, 2)[0]) ?? self::Football;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function routeName(string $name): string
    {
        return $this === self::Football ? $name : $this->value.'.'.$name;
    }

    public function route(string $name, mixed $parameters = []): string
    {
        return route($this->routeName($name), $parameters);
    }
}
