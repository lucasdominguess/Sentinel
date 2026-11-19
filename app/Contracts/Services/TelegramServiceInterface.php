<?php

namespace App\Contracts\Services;

interface TelegramServiceInterface
{
    public function configurado(): bool;

    public function enviarFoto(string $caminho, string $legenda = ''): void;

    public function enviarTexto(string $texto): void;
}
