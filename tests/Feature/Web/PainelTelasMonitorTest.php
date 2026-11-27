<?php

namespace Tests\Feature\Web;

use App\Models\Acao;
use App\Models\Cotacao;
use App\Models\Movimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Telas migradas para layouts.monitor (topo unificado). Cada uma precisa responder 200,
// renderizar a nav completa e mostrar os dados criados por factory.
class PainelTelasMonitorTest extends TestCase
{
    use RefreshDatabase;

    private Acao $acao;

    private Movimentacao $movimentacao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->acao = Acao::factory()->create([
            'ticker' => 'VALE3.SA',
            'nome' => 'Vale S.A.',
        ]);

        Cotacao::factory()->create([
            'acao_id' => $this->acao->id,
            'preco' => 62.35,
        ]);

        $this->movimentacao = Movimentacao::factory()->create([
            'acao_id' => $this->acao->id,
            'tipo' => 'compra',
            'preco' => 50,
            'quantidade' => 10,
            'total' => 500,
            'data' => '2026-01-10',
        ]);
    }

    public static function telas(): array
    {
        return [
            'Registrar movimentação' => ['registrar'],
            'Movimentações' => ['movimentacoes'],
            'Editar movimentação' => ['editar-movimentacao'],
            'Cadastro de ativos' => ['cadastro-ativos'],
            'Adicionar ticket' => ['adicionar-ticket'],
            'Editar ativo' => ['editar-ativo'],
            'Detalhes do ativo' => ['detalhes-ativo'],
            'Cálculo de cotas' => ['calculo-cotas'],
            'Cálculo de porcentagem' => ['calculo-porcentagem'],
            'Ação (show)' => ['acao-show'],
        ];
    }

    public static function rotulosDaNav(): array
    {
        return ['Ações', 'FIIs', 'ETFs', 'Carteira', 'Ferramentas', 'Cadastro'];
    }

    private function urlDaTela(string $chave): string
    {
        return match ($chave) {
            'registrar' => route('painel.movimentacoes.create'),
            'movimentacoes' => route('painel.movimentacoes.index'),
            'editar-movimentacao' => route('painel.movimentacoes.edit', $this->movimentacao),
            'cadastro-ativos' => route('painel.ativos.index'),
            'adicionar-ticket' => route('painel.adicionar'),
            'editar-ativo' => route('painel.ativos.edit', $this->acao),
            'detalhes-ativo' => route('painel.ativos.show', $this->acao),
            'calculo-cotas' => route('painel.calculo'),
            'calculo-porcentagem' => route('painel.porcentagem'),
            'acao-show' => route('painel.show', $this->acao),
        };
    }

    #[DataProvider('telas')]
    public function test_tela_responde_200(string $chave): void
    {
        $this->get($this->urlDaTela($chave))->assertOk();
    }

    #[DataProvider('telas')]
    public function test_tela_renderiza_nav_completa(string $chave): void
    {
        $html = $this->get($this->urlDaTela($chave))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<nav class="nav" aria-label="Principal">.*?<\/nav>/s',
            $html,
            "A tela {$chave} não renderizou a nav principal.",
        );

        preg_match('/<nav class="nav" aria-label="Principal">(.*?)<\/nav>/s', $html, $nav);
        $nav = $nav[1];

        foreach (self::rotulosDaNav() as $rotulo) {
            $this->assertStringContainsString($rotulo, $nav, "A tela {$chave} não tem o item {$rotulo} na nav.");
        }

        foreach (['painel.index', 'painel.fiis', 'painel.etfs', 'painel.carteira', 'painel.calculo', 'painel.adicionar'] as $rota) {
            $this->assertStringContainsString(route($rota), $nav, "A tela {$chave} não linka {$rota} na nav.");
        }
    }

    public function test_telas_com_dados_mostram_o_ativo_criado_por_factory(): void
    {
        $this->get(route('painel.ativos.show', $this->acao))
            ->assertOk()
            ->assertSee('VALE3.SA')
            ->assertSee('Vale S.A.');

        $this->get(route('painel.ativos.edit', $this->acao))
            ->assertOk()
            ->assertSee('value="VALE3.SA"', false)
            ->assertSee('value="Vale S.A."', false);

        $this->get(route('painel.show', $this->acao))
            ->assertOk()
            ->assertSee('VALE3.SA');

        $this->get(route('painel.movimentacoes.edit', $this->movimentacao))
            ->assertOk()
            ->assertSee('VALE3.SA')
            ->assertSee('value="10"', false);
    }

    // Ticket recém-cadastrado (tela "Adicionar ticket" avisa que o coletor busca a cotação depois):
    // sem cotação e sem movimentação, as telas não podem quebrar.
    public function test_telas_nao_quebram_ativo_recem_cadastrado_sem_cotacao(): void
    {
        $novo = Acao::factory()->fii()->create(['ticker' => 'HGLG11.SA', 'nome' => null]);

        $this->get(route('painel.ativos.show', $novo))->assertOk()->assertSee('HGLG11.SA');
        $this->get(route('painel.ativos.edit', $novo))->assertOk()->assertSee('value="HGLG11.SA"', false);
        $this->get(route('painel.show', $novo))->assertOk()->assertSee('HGLG11.SA');
        $this->get(route('painel.ativos.index'))->assertOk()->assertSee('HGLG11.SA');
        $this->get(route('painel.calculo'))->assertOk()->assertSee('HGLG11.SA');
        $this->get(route('painel.movimentacoes.create'))->assertOk()->assertSee('HGLG11.SA');
    }

    public function test_telas_nao_quebram_ativo_inativo(): void
    {
        $inativo = Acao::factory()->inativo()->create(['ticker' => 'OLD3.SA']);

        $this->get(route('painel.ativos.show', $inativo))->assertOk()->assertSee('OLD3.SA');
        $this->get(route('painel.ativos.edit', $inativo))->assertOk();
        $this->get(route('painel.show', $inativo))->assertOk();
    }

    public function test_listas_e_selects_mostram_o_ativo_criado_por_factory(): void
    {
        $this->get(route('painel.ativos.index'))->assertOk()->assertSee('VALE3.SA');
        $this->get(route('painel.movimentacoes.index'))->assertOk()->assertSee('VALE3.SA');
        $this->get(route('painel.movimentacoes.create'))->assertOk()->assertSee('VALE3.SA');
        $this->get(route('painel.calculo'))->assertOk()->assertSee('VALE3.SA');
    }
}
