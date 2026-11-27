<?php

namespace Database\Factories;

use App\Models\Acao;
use App\Models\Cotacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cotacao>
 */
class CotacaoFactory extends Factory
{
    protected $model = Cotacao::class;

    public function definition(): array
    {
        return [
            'acao_id' => Acao::factory(),
            'preco' => fake()->randomFloat(6, 10, 100),
            'fechamento_anterior' => fake()->randomFloat(6, 10, 100),
            'capturado_em' => now(),
        ];
    }
}
