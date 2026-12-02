<?php

namespace App\Contracts\Repositories;

use App\Models\Coleta;

interface ColetaRepositoryInterface
{
    public function ultima(): ?Coleta;

    public function ultimaConcluida(string $origem): ?Coleta;

    public function porId(int $id): ?Coleta;
}
