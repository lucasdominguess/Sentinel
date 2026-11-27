<?php

namespace Tests\Feature\Web;

use App\Models\Acao;
use App\Models\Movimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Formulários web das telas migradas. Erros de validação nas rotas web voltam com 302 e
// erros na sessão (e aparecem na tela); o 422 é da API JSON, não destas rotas.
class PainelFormulariosTest extends TestCase
{
    use RefreshDatabase;

    private Acao $acao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->acao = Acao::factory()->create([
            'ticker' => 'VALE3.SA',
            'nome' => 'Vale S.A.',
            'tipo' => 'acao',
        ]);
    }

    private function movimentacaoValida(array $extra = []): array
    {
        return array_merge([
            'acao_id' => $this->acao->id,
            'tipo' => 'compra',
            'preco' => '50.00',
            'quantidade' => 10,
            'data' => Carbon::yesterday()->toDateString(),
        ], $extra);
    }

    public function test_registrar_compra_valida_redireciona_com_sucesso(): void
    {
        $this->post(route('painel.movimentacoes.store'), $this->movimentacaoValida())
            ->assertRedirect(route('painel.movimentacoes.create'))
            ->assertSessionHas('sucesso');

        $mov = Movimentacao::query()->sole();
        $this->assertSame($this->acao->id, $mov->acao_id);
        $this->assertSame('compra', $mov->tipo->value);
        $this->assertSame(10, $mov->quantidade);
        $this->assertEqualsWithDelta(500.0, (float) $mov->total, 0.001);
    }

    public function test_registrar_com_campos_invalidos_mostra_os_erros_na_tela(): void
    {
        $this->from(route('painel.movimentacoes.create'))
            ->post(route('painel.movimentacoes.store'), $this->movimentacaoValida([
                'acao_id' => 999999,
                'preco' => '0',
                'quantidade' => 0,
                'data' => Carbon::tomorrow()->toDateString(),
            ]))
            ->assertRedirect(route('painel.movimentacoes.create'))
            ->assertSessionHasErrors(['acao_id', 'preco', 'quantidade', 'data']);

        $this->assertDatabaseCount('movimentacoes', 0);

        $this->get(route('painel.movimentacoes.create'))
            ->assertSee('Ativo inválido.')
            ->assertSee('O preço deve ser maior que zero.')
            ->assertSee('A quantidade deve ser de ao menos 1 cota.')
            ->assertSee('A data da movimentação não pode ser futura.');
    }

    public function test_registrar_venda_acima_do_saldo_mostra_o_erro(): void
    {
        $this->from(route('painel.movimentacoes.create'))
            ->post(route('painel.movimentacoes.store'), $this->movimentacaoValida([
                'tipo' => 'venda',
                'quantidade' => 5,
            ]))
            ->assertSessionHasErrors('quantidade');

        $this->assertDatabaseCount('movimentacoes', 0);

        $this->get(route('painel.movimentacoes.create'))
            ->assertSee('excede o saldo de 0 cota(s) de VALE3.SA');
    }

    public function test_editar_movimentacao_valida_redireciona_com_sucesso(): void
    {
        $mov = Movimentacao::factory()->create([
            'acao_id' => $this->acao->id,
            'tipo' => 'compra',
            'preco' => 50,
            'quantidade' => 10,
            'total' => 500,
            'data' => '2026-01-10',
        ]);

        $this->put(route('painel.movimentacoes.update', $mov), [
            'acao_id' => $this->acao->id,
            'tipo' => 'compra',
            'preco' => '40.00',
            'quantidade' => 20,
            'data' => '2026-01-10',
        ])
            ->assertRedirect(route('painel.movimentacoes.index'))
            ->assertSessionHas('sucesso');

        $mov->refresh();
        $this->assertSame(20, $mov->quantidade);
        $this->assertEqualsWithDelta(800.0, (float) $mov->total, 0.001);
    }

    public function test_editar_movimentacao_invalida_mantem_o_registro(): void
    {
        $mov = Movimentacao::factory()->create([
            'acao_id' => $this->acao->id,
            'tipo' => 'compra',
            'preco' => 50,
            'quantidade' => 10,
            'total' => 500,
            'data' => '2026-01-10',
        ]);

        $this->from(route('painel.movimentacoes.edit', $mov))
            ->put(route('painel.movimentacoes.update', $mov), [
                'acao_id' => $this->acao->id,
                'tipo' => 'compra',
                'preco' => '0',
                'quantidade' => 0,
                'data' => '2026-01-10',
            ])
            ->assertSessionHasErrors(['preco', 'quantidade']);

        $mov->refresh();
        $this->assertSame(10, $mov->quantidade);
    }

    public function test_cadastrar_ticket_valido_redireciona_com_sucesso(): void
    {
        $this->post(route('painel.adicionar.store'), [
            'ticker' => 'PETR4.SA',
            'tipo' => 'acao',
        ])
            ->assertRedirect(route('painel.adicionar'))
            ->assertSessionHas('sucesso');

        $this->assertDatabaseHas('acoes', ['ticker' => 'PETR4.SA', 'tipo' => 'acao']);
    }

    public function test_cadastrar_ticket_duplicado_mostra_o_erro(): void
    {
        $this->from(route('painel.adicionar'))
            ->post(route('painel.adicionar.store'), [
                'ticker' => 'VALE3.SA',
                'tipo' => 'acao',
            ])
            ->assertSessionHasErrors('ticker');

        $this->get(route('painel.adicionar'))->assertSee('Esse ticker já está cadastrado.');
    }

    public function test_cadastrar_ticket_sem_tipo_mostra_o_erro(): void
    {
        $this->from(route('painel.adicionar'))
            ->post(route('painel.adicionar.store'), [
                'ticker' => 'BBAS3.SA',
            ])
            ->assertSessionHasErrors('tipo');

        $this->assertDatabaseMissing('acoes', ['ticker' => 'BBAS3.SA']);
    }

    public function test_editar_ativo_valido_redireciona_com_sucesso(): void
    {
        $this->put(route('painel.ativos.update', $this->acao), [
            'ticker' => 'VALE3.SA',
            'nome' => 'Vale ON',
            'setor' => 'Materiais básicos',
            'segmento' => 'Mineração',
            'moeda' => 'BRL',
            'tipo' => 'acao',
            'ativo' => '1',
        ])
            ->assertRedirect(route('painel.ativos.index'))
            ->assertSessionHas('sucesso');

        $this->acao->refresh();
        $this->assertSame('Vale ON', $this->acao->nome);
        $this->assertSame('Mineração', $this->acao->segmento);
    }

    public function test_editar_ativo_com_ticker_de_outro_ativo_mostra_o_erro(): void
    {
        Acao::factory()->create(['ticker' => 'ITUB4.SA']);

        $this->from(route('painel.ativos.edit', $this->acao))
            ->put(route('painel.ativos.update', $this->acao), [
                'ticker' => 'ITUB4.SA',
                'tipo' => 'acao',
                'ativo' => '1',
            ])
            ->assertSessionHasErrors('ticker');

        $this->acao->refresh();
        $this->assertSame('VALE3.SA', $this->acao->ticker);
    }

    public function test_editar_ativo_com_tipo_invalido_mostra_o_erro(): void
    {
        $this->from(route('painel.ativos.edit', $this->acao))
            ->put(route('painel.ativos.update', $this->acao), [
                'ticker' => 'VALE3.SA',
                'tipo' => 'cripto',
                'ativo' => '1',
            ])
            ->assertSessionHasErrors('tipo');
    }
}
