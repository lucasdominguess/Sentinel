<?php

namespace Database\Factories;

use App\Enums\TipoMovimentacao;
use App\Models\Acao;
use App\Models\Movimentacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Movimentacao>
 */
class MovimentacaoFactory extends Factory
{
    protected $model = Movimentacao::class;

    public function definition(): array
    {
        $preco = fake()->randomFloat(2, 1, 100);
        $quantidade = fake()->numberBetween(1, 100);

        return [
            'acao_id' => Acao::factory(),
            'tipo' => TipoMovimentacao::COMPRA->value,
            'preco' => $preco,
            'quantidade' => $quantidade,
            'total' => round($preco * $quantidade, 2),
            'data' => fake()->dateTimeBetween('-1 year', '-1 day')->format('Y-m-d'),
        ];
    }

    public function venda(): static
    {
        return $this->state(fn () => ['tipo' => TipoMovimentacao::VENDA->value]);
    }
}
