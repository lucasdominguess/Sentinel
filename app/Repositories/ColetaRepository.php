<?php

namespace App\Repositories;

use App\Contracts\Repositories\ColetaRepositoryInterface;
use App\Models\Coleta;

class ColetaRepository implements ColetaRepositoryInterface
{
    public function __construct(
        private Coleta $coletaModel,
    ) {}

    public function ultima(): ?Coleta
    {
        return $this->coletaModel->query()
            ->orderByDesc('inicio')
            ->orderByDesc('id')
            ->first();
    }

    // Execução terminada (fim preenchido) mais recente da origem pedida
    public function ultimaConcluida(string $origem): ?Coleta
    {
        return $this->coletaModel->query()
            ->where('origem', $origem)
            ->whereNotNull('fim')
            ->orderByDesc('inicio')
            ->orderByDesc('id')
            ->first();
    }

    public function porId(int $id): ?Coleta
    {
        return $this->coletaModel->query()->find($id);
    }
}
