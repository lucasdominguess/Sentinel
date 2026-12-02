<?php

namespace Tests\Unit\Services;

use App\Contracts\Services\CotacoesCarteiraServiceInterface;
use App\Models\Acao;
use App\Models\Coleta;
use App\Models\Movimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\CenarioCotacoesCarteira;
use Tests\TestCase;

// Regras de disparo (situacao), montagem do relatório e marcador de envios, sem HTTP nem Process.
class CotacoesCarteiraServiceTest extends TestCase
{
    use RefreshDatabase;
    use CenarioCotacoesCarteira;

    private CotacoesCarteiraServiceInterface $servico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCenario();
        $this->servico = app(CotacoesCarteiraServiceInterface::class);
    }

    protected function tearDown(): void
    {
        $this->encerrarCenario();
        parent::tearDown();
    }

    private function motivo(?int $coletaId = null, bool $forcar = false): string
    {
        return $this->servico->situacao($forcar, $coletaId)['motivo'];
    }

    public function test_situacao_pendente_quando_a_coleta_de_hoje_esta_pronta(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        $this->assertSame('pendente', $this->motivo());
        $this->assertNotNull($this->servico->coletaPendente());
    }

    public function test_situacao_em_andamento_quando_a_coleta_ainda_nao_terminou(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta(['fim' => null]);
        $this->cotacao($acao);

        $this->assertSame('em_andamento', $this->motivo());
        $this->assertNull($this->servico->coletaPendente());
    }

    public function test_situacao_sem_coleta_quando_nao_ha_coleta_concluida_hoje(): void
    {
        $this->ativoComPosicao();

        $this->assertSame('sem_coleta', $this->motivo());
    }

    public function test_situacao_nao_encontrada_para_id_inexistente(): void
    {
        $this->assertSame('nao_encontrada', $this->motivo(999));
    }

    public function test_situacao_origem_para_coleta_que_nao_e_da_rotina(): void
    {
        $backfill = $this->coleta(['origem' => 'backfill']);

        $this->assertSame('origem', $this->motivo($backfill->id));
    }

    public function test_situacao_enviada_depois_do_envio_bem_sucedido(): void
    {
        $acao = $this->ativoComPosicao();
        $coleta = $this->coleta();
        $this->cotacao($acao);

        $this->servico->registrarEnvio($coleta->id, true);

        $this->assertSame('enviada', $this->motivo());
    }

    public function test_situacao_descartada_depois_do_descarte(): void
    {
        $acao = $this->ativoComPosicao();
        $coleta = $this->coleta();
        $this->cotacao($acao);

        $this->servico->registrarDescarte($coleta->id, 'abortada');

        $this->assertSame('descartada', $this->motivo());
    }

    public function test_situacao_desistiu_depois_de_tres_falhas(): void
    {
        $acao = $this->ativoComPosicao();
        $coleta = $this->coleta();
        $this->cotacao($acao);

        $this->servico->registrarEnvio($coleta->id, false);
        $this->servico->registrarEnvio($coleta->id, false);
        $this->assertSame('pendente', $this->motivo());

        $this->servico->registrarEnvio($coleta->id, false);
        $this->assertSame('desistiu', $this->motivo());
    }

    public function test_situacao_abortada_quando_nenhum_ativo_foi_coletado(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta(['ativos_ok' => 0, 'ativos_falha' => 1, 'erro' => 'falha']);
        $this->cotacao($acao);

        $this->assertSame('abortada', $this->motivo());
    }

    public function test_situacao_parcial_quando_a_coleta_cobriu_menos_ativos_que_os_monitorados(): void
    {
        $acao = $this->ativoComPosicao();
        Acao::factory()->create(['ticker' => 'ITUB4.SA']);
        $this->coleta(['ativos_ok' => 1, 'ativos_falha' => 0]);
        $this->cotacao($acao);

        $this->assertSame('parcial', $this->motivo());
        $this->assertSame('pendente', $this->motivo(null, true));
    }

    public function test_situacao_carteira_vazia_quando_nao_ha_posicao_aberta(): void
    {
        Acao::factory()->create(['ticker' => 'PETR4.SA']);
        $this->coleta();

        $this->assertSame('carteira_vazia', $this->motivo());
    }

    public function test_situacao_feriado_sem_pregao_regular_e_forcar_ignora(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao, ['estado_mercado' => 'CLOSED']);

        $this->assertSame('feriado', $this->motivo());
        $this->assertSame('pendente', $this->motivo(null, true));
    }

    public function test_relatorio_tem_o_contrato_que_a_view_recebe(): void
    {
        $acao = $this->ativoComPosicao(['ticker' => 'VALE3.SA', 'nome' => 'Vale S.A.']);
        $coleta = $this->coleta();
        $this->cotacao($acao);

        $relatorio = $this->servico->relatorio($coleta->id);

        foreach (['coleta', 'data', 'hora', 'totais', 'ativos', 'ocultos', 'destaques'] as $chave) {
            $this->assertArrayHasKey($chave, $relatorio);
        }
        foreach (['patrimonio', 'variacao_dia', 'variacao_dia_pct', 'investido', 'valorizacao', 'valorizacao_pct', 'altas', 'quedas', 'atualizados', 'total'] as $chave) {
            $this->assertArrayHasKey($chave, $relatorio['totais']);
        }

        $this->assertSame('2026-11-25', $relatorio['data']);
        $this->assertSame('10:00', $relatorio['hora']);
        $this->assertSame(0, $relatorio['ocultos']);
        $this->assertSame('VALE3.SA', $relatorio['ativos'][0]['ticker']);
        $this->assertTrue($relatorio['ativos'][0]['atualizado']);
    }

    public function test_relatorio_recusa_coleta_que_nao_terminou(): void
    {
        $coleta = $this->coleta(['fim' => null]);

        $this->expectException(RuntimeException::class);
        $this->servico->relatorio($coleta->id);
    }

    public function test_ativos_ordenados_por_variacao_do_dia_com_sem_cotacao_por_ultimo(): void
    {
        $a = $this->ativoComPosicao(['ticker' => 'VALE3.SA']);
        $b = $this->ativoComPosicao(['ticker' => 'PETR4.SA']);
        $c = $this->ativoComPosicao(['ticker' => 'ITUB4.SA']);
        $d = $this->ativoComPosicao(['ticker' => 'BBAS3.SA']);
        $coleta = $this->coleta();

        $this->cotacao($a, ['variacao_dia_pct' => 1.0]);
        $this->cotacao($b, ['variacao_dia_pct' => -3.0]);
        $this->cotacao($c, ['variacao_dia_pct' => 5.0]);
        // BBAS3 não foi cotado nesta coleta: a última conhecida é de ontem
        $this->cotacao($d, ['capturado_em' => '2026-11-24 10:01:00']);

        $ativos = $this->servico->relatorio($coleta->id)['ativos'];

        $this->assertSame(['ITUB4.SA', 'VALE3.SA', 'PETR4.SA', 'BBAS3.SA'], array_column($ativos, 'ticker'));
        $this->assertFalse($ativos[3]['atualizado']);
        $this->assertSame('2026-11-24 10:01:00', $ativos[3]['capturado_em']);
    }

    public function test_ativo_vendido_por_completo_nao_aparece(): void
    {
        $segue = $this->ativoComPosicao(['ticker' => 'VALE3.SA']);
        $vendido = $this->ativoComPosicao(['ticker' => 'PETR4.SA'], 30, 5, '2026-11-05');
        Movimentacao::factory()->venda()->create([
            'acao_id' => $vendido->id,
            'preco' => 35,
            'quantidade' => 5,
            'total' => 175,
            'data' => '2026-11-20',
        ]);
        $coleta = $this->coleta();
        $this->cotacao($segue);
        $this->cotacao($vendido);

        $tickers = array_column($this->servico->relatorio($coleta->id)['ativos'], 'ticker');

        $this->assertSame(['VALE3.SA'], $tickers);
    }

    public function test_carteira_grande_mostra_20_linhas_e_conta_os_ocultos(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $acao = $this->ativoComPosicao(['ticker' => sprintf('AT%02d3.SA', $i)], 10 + $i, 10);
            $this->cotacao($acao, ['variacao_dia_pct' => $i]);
        }
        $coleta = $this->coleta();

        $relatorio = $this->servico->relatorio($coleta->id);

        $this->assertCount(20, $relatorio['ativos']);
        $this->assertSame(5, $relatorio['ocultos']);
        $this->assertSame(25, $relatorio['totais']['total']);
        $this->assertSame(25, $relatorio['totais']['atualizados']);
    }

    public function test_variacao_do_dia_da_carteira_soma_so_os_atualizados_e_patrimonio_soma_todos(): void
    {
        $atualizado = $this->ativoComPosicao(['ticker' => 'VALE3.SA']);
        $semCotacao = $this->ativoComPosicao(['ticker' => 'PETR4.SA']);
        $coleta = $this->coleta();
        $this->cotacao($atualizado);
        $this->cotacao($semCotacao, ['capturado_em' => '2026-11-24 10:01:00']);

        $relatorio = $this->servico->relatorio($coleta->id);
        $ativos = collect($relatorio['ativos']);
        $totais = $relatorio['totais'];

        $this->assertSame(1, $totais['atualizados']);
        $this->assertSame(2, $totais['total']);
        $this->assertEqualsWithDelta(
            round($ativos->firstWhere('ticker', 'VALE3.SA')['variacao_dia_reais'], 2),
            $totais['variacao_dia'],
            0.01,
        );
        $this->assertEqualsWithDelta(round($ativos->sum('valor_atual'), 2), $totais['patrimonio'], 0.01);
    }

    public function test_destaques_trazem_maior_alta_e_maior_queda_entre_os_atualizados(): void
    {
        $alta = $this->ativoComPosicao(['ticker' => 'ITUB4.SA']);
        $queda = $this->ativoComPosicao(['ticker' => 'PETR4.SA']);
        $meio = $this->ativoComPosicao(['ticker' => 'VALE3.SA']);
        $coleta = $this->coleta();
        $this->cotacao($alta, ['variacao_dia_pct' => 5.0]);
        $this->cotacao($queda, ['variacao_dia_pct' => -3.0]);
        $this->cotacao($meio, ['variacao_dia_pct' => 1.0]);

        $destaques = $this->servico->relatorio($coleta->id)['destaques'];

        $this->assertSame('ITUB4.SA', $destaques['alta']['ticker']);
        $this->assertSame('PETR4.SA', $destaques['queda']['ticker']);
    }

    public function test_marcador_nao_e_sobrescrito_por_coleta_mais_antiga(): void
    {
        Storage::fake('local');
        $acao = $this->ativoComPosicao();
        $antiga = $this->coleta(['inicio' => '2026-11-25 10:00:00', 'fim' => '2026-11-25 10:02:00']);
        $nova = $this->coleta(['inicio' => '2026-11-25 11:00:00', 'fim' => '2026-11-25 11:02:00']);
        $this->cotacao($acao, ['capturado_em' => '2026-11-25 11:01:00']);

        $this->servico->registrarEnvio($nova->id, true);
        $this->servico->registrarEnvio($antiga->id, false);

        $marcador = json_decode((string) Storage::disk('local')->get('telegram/cotacoes-carteira.json'), true);
        $this->assertSame($nova->id, $marcador['coleta_id']);
        $this->assertNotNull($marcador['enviado_em']);
    }

    public function test_tentativas_sao_contadas_por_coleta(): void
    {
        Storage::fake('local');
        $acao = $this->ativoComPosicao();
        $primeira = $this->coleta(['inicio' => '2026-11-25 10:00:00', 'fim' => '2026-11-25 10:02:00']);
        $this->cotacao($acao);

        $this->servico->registrarEnvio($primeira->id, false);
        $this->servico->registrarEnvio($primeira->id, false);
        $marcador = json_decode((string) Storage::disk('local')->get('telegram/cotacoes-carteira.json'), true);
        $this->assertSame(2, $marcador['tentativas']);

        $segunda = $this->coleta(['inicio' => '2026-11-25 11:00:00', 'fim' => '2026-11-25 11:02:00']);
        $this->servico->registrarEnvio($segunda->id, false);
        $marcador = json_decode((string) Storage::disk('local')->get('telegram/cotacoes-carteira.json'), true);
        $this->assertSame($segunda->id, $marcador['coleta_id']);
        $this->assertSame(1, $marcador['tentativas']);
    }
}
