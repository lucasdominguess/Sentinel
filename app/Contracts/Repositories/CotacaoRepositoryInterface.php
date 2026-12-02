<?php

namespace App\Contracts\Repositories;

use Illuminate\Support\Collection;

interface CotacaoRepositoryInterface
{
    public function daColeta(array $acaoIds, string $inicio, string $fim): Collection;

    public function ultimasConhecidas(array $acaoIds, ?string $ate = null): Collection;

    public function houvePregao(array $acaoIds, string $data): bool;

    public function ativosMonitorados(): int;
}
