<?php

namespace App\Contracts\Services;

interface AnaliseCarteiraServiceInterface
{
    public static function hoje(): string;

    public function intervalo(string $periodo, string $data): array;

    public function analise(string $periodo, ?string $data = null): array;
}
