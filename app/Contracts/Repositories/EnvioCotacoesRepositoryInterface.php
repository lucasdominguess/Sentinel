<?php

namespace App\Contracts\Repositories;

interface EnvioCotacoesRepositoryInterface
{
    public function ultimo(): ?array;

    public function salvar(array $estado): void;
}
