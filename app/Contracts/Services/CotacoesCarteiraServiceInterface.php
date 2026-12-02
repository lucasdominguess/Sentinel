<?php

namespace App\Contracts\Services;

use App\DTOs\ColetaResponseDTO;

interface CotacoesCarteiraServiceInterface
{
    public function coletaPendente(bool $forcar = false, ?int $coletaId = null): ?ColetaResponseDTO;

    public function situacao(bool $forcar = false, ?int $coletaId = null): array;

    public function relatorio(int $coletaId): array;

    public function registrarEnvio(int $coletaId, bool $sucesso): void;

    public function registrarDescarte(int $coletaId, string $motivo): void;
}
