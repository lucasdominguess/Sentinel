<?php

namespace Database\Factories;

use App\Enums\TipoAtivo;
use App\Models\Acao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Acao>
 */
class AcaoFactory extends Factory
{
    protected $model = Acao::class;

    public function definition(): array
    {
        return [
            'ticker' => strtoupper(fake()->unique()->bothify('????#')) . '.SA',
            'nome' => fake()->company(),
            'setor' => 'Financeiro',
            'segmento' => 'Bancos',
            'moeda' => 'BRL',
            'tipo' => TipoAtivo::ACAO->value,
            'ativo' => true,
        ];
    }

    public function fii(): static
    {
        return $this->state(fn () => ['tipo' => TipoAtivo::FII->value]);
    }

    public function etf(): static
    {
        return $this->state(fn () => ['tipo' => TipoAtivo::ETF->value]);
    }

    public function inativo(): static
    {
        return $this->state(fn () => ['ativo' => false]);
    }
}
