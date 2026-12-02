<?php

namespace Tests\Unit\Services\Telegram;

use App\Services\AnaliseCarteiraService;
use App\Services\Telegram\BannerAnalise;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Banner da análise (AnaliseCarteiraService::analise) com análises montadas à mão no formato
// do contrato. Só formatação, legenda e texto: não toca no banco.
class BannerAnaliseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 19:45:00', AnaliseCarteiraService::FUSO));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ativo(string $ticker, ?float $ganhoPct, float $ganho, ?float $valorizacaoPct): array
    {
        return [
            'acao_id' => 1,
            'ticker' => $ticker,
            'nome' => 'Empresa',
            'tipo' => 'acao',
            'ganho' => $ganho,
            'ganho_pct' => $ganhoPct,
            'aportes' => 0.0,
            'resgates' => 0.0,
            'realizado' => 0.0,
            'quantidade' => 100,
            'preco_medio' => 50.0,
            'preco' => 60.0,
            'valor' => 6000.0,
            'investido' => 5000.0,
            'valorizacao' => 1000.0,
            'valorizacao_pct' => $valorizacaoPct,
        ];
    }

    // Análise diária de 1/12/2026: uma alta, uma queda e um ativo sem cotação (ganho_pct nulo)
    private function analise(): array
    {
        return [
            'periodo' => 'dia',
            'rotulo' => 'Diária',
            'data' => '2026-12-01',
            'vazio' => false,
            'de' => '2026-12-01',
            'ate' => '2026-12-01',
            'fim' => '2026-12-01',
            'pregao' => '2026-12-01',
            'base' => '2026-11-30',
            'pregoes' => 1,
            'totais' => [
                'patrimonio' => 15000.0,
                'valor_inicial' => 13765.44,
                'ganho' => 1234.56,
                'rentabilidade' => 8.23,
                'aportes' => 0.0,
                'resgates' => 0.0,
                'fluxo' => 0.0,
                'realizado' => 0.0,
                'investido' => 12000.0,
                'valorizacao' => 3000.0,
                'valorizacao_pct' => 25.0,
            ],
            'ativos' => [
                $this->ativo('VALE3.SA', 10.0, 500.0, 20.0),
                $this->ativo('PETR4.SA', -4.0, -200.0, -2.0),
                $this->ativo('ITUB4.SA', null, 0.0, null),
            ],
            'destaques' => [
                'altas' => [['ticker' => 'VALE3.SA', 'ganho_pct' => 10.0]],
                'quedas' => [['ticker' => 'PETR4.SA', 'ganho_pct' => -4.0]],
            ],
        ];
    }

    public function test_legenda_e_so_data_e_hora_do_relatorio(): void
    {
        $this->assertSame('01/12/2026 às 19:45', (new BannerAnalise())->legenda($this->analise()));
    }

    public function test_legenda_e_rodape_do_svg_mostram_o_mesmo_minuto_quando_o_relogio_avanca_depois(): void
    {
        $banner = new BannerAnalise();
        $legenda = $banner->legenda($this->analise());

        Carbon::setTestNow(Carbon::parse('2026-12-01 19:52:00', AnaliseCarteiraService::FUSO));
        $svg = $banner->svg($this->analise());

        $this->assertSame('01/12/2026 às 19:45', $legenda);
        $this->assertStringContainsString('Gerado em 01/12/2026 às 19:45', $svg);
        $this->assertStringNotContainsString('19:52', $svg);
    }

    public function test_legenda_e_rodape_do_svg_mostram_o_mesmo_minuto_quando_o_svg_sai_primeiro(): void
    {
        $banner = new BannerAnalise();
        $svg = $banner->svg($this->analise());

        Carbon::setTestNow(Carbon::parse('2026-12-01 19:52:00', AnaliseCarteiraService::FUSO));
        $legenda = $banner->legenda($this->analise());

        $this->assertSame('01/12/2026 às 19:45', $legenda);
        $this->assertStringContainsString('Gerado em 01/12/2026 às 19:45', $svg);
    }

    public function test_texto_mantem_titulo_resultado_altas_quedas_e_lista_de_ativos(): void
    {
        $texto = (new BannerAnalise())->texto($this->analise());

        $this->assertSame(implode("\n", [
            '<b>Sentinel · Análise diária</b> — Terça-feira, 1 de dezembro de 2026',
            'Resultado: <b>+R$ 1.234,56</b> (▲ 8,23%)',
            'Patrimônio: R$ 15.000,00',
            'Vs. preço médio: +R$ 3.000,00 (▲ 25,00%)',
            'Altas: VALE3 ▲ 10,00%',
            'Quedas: PETR4 ▼ 4,00%',
            '',
            '<b>VALE3</b> ▲ 10,00% · +R$ 500,00 · PM ▲ 20,00%',
            '<b>PETR4</b> ▼ 4,00% · −R$ 200,00 · PM ▼ 2,00%',
            '<b>ITUB4</b> — · R$ 0,00',
        ]), $texto);
    }

    public function test_texto_mostra_compras_e_vendas_quando_houve_movimento(): void
    {
        $analise = $this->analise();
        $analise['totais']['aportes'] = 500.0;
        $analise['totais']['resgates'] = 100.0;

        $this->assertStringContainsString(
            "Vs. preço médio: +R$ 3.000,00 (▲ 25,00%)\nCompras R$ 500,00 · vendas R$ 100,00\n",
            (new BannerAnalise())->texto($analise),
        );
    }
}
