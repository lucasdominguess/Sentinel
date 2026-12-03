<?php

namespace Tests\Unit\Services\Telegram;

use App\Services\AnaliseCarteiraService;
use App\Services\Telegram\BannerCotacoesCarteira;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\Support\CenarioCotacoesCarteira;
use Tests\TestCase;

// Banner (SVG da view, PNG via rsvg-convert falso, legenda e texto) com relatórios montados
// à mão no formato do contrato de CotacoesCarteiraService::relatorio().
class BannerCotacoesCarteiraTest extends TestCase
{
    use CenarioCotacoesCarteira;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCenario();
    }

    protected function tearDown(): void
    {
        $this->encerrarCenario();
        parent::tearDown();
    }

    private function banner(): BannerCotacoesCarteira
    {
        return app(BannerCotacoesCarteira::class);
    }

    private function ativo(int $i, bool $atualizado = true, array $extra = []): array
    {
        $pct = $atualizado ? ($i % 2 === 0 ? 1.5 + $i : -(1.0 + $i)) : null;

        return array_merge([
            'ticker' => sprintf('AT%02d3.SA', $i),
            'nome' => "Empresa {$i}",
            'tipo' => 'acao',
            'quantidade' => 10,
            'preco_medio' => 50.0,
            'valor_atual' => 600.0,
            'valorizacao_pct' => 20.0,
            'variacao_dia_reais' => $atualizado ? 12.5 : null,
            'preco' => $atualizado ? 60.0 : 58.0,
            'variacao_dia_pct' => $pct,
            'abertura' => 58.5,
            'minima_dia' => 58.0,
            'maxima_dia' => 61.0,
            'minima_52s' => 40.0,
            'maxima_52s' => 70.0,
            'volume' => 1000,
            'volume_medio' => 800,
            'dividend_yield' => 5.5,
            'preco_lucro' => 9.2,
            'ultimo_dividendo' => 0.5,
            'ultimo_dividendo_data' => '2026-10-01',
            'atualizado' => $atualizado,
            'capturado_em' => $atualizado ? '2026-11-25 10:01:00' : '2026-11-24 10:01:00',
        ], $extra);
    }

    // Relatório com $n ativos (até 20 na lista, como o Service entrega) e $ocultos
    private function relatorio(int $n, int $ocultos = 0, ?array $ativos = null): array
    {
        $lista = $ativos ?? array_map(fn ($i) => $this->ativo($i), range(1, $n));

        return [
            'coleta' => ['id' => 7, 'inicio' => '2026-11-25 10:00:00', 'fim' => '2026-11-25 10:02:00', 'ativos_ok' => $n, 'ativos_falha' => 0, 'com_falha' => false],
            'data' => '2026-11-25',
            'hora' => '10:00',
            'totais' => [
                'patrimonio' => 15000.0,
                'variacao_dia' => 125.0,
                'variacao_dia_pct' => 0.83,
                'investido' => 12000.0,
                'valorizacao' => 3000.0,
                'valorizacao_pct' => 25.0,
                'altas' => 3,
                'quedas' => 2,
                'atualizados' => $n,
                'total' => $n + $ocultos,
            ],
            'ativos' => $lista,
            'ocultos' => $ocultos,
            'destaques' => [
                'alta' => ['ticker' => 'AT0113.SA', 'variacao_dia_pct' => 6.5],
                'queda' => ['ticker' => 'AT0213.SA', 'variacao_dia_pct' => -3.0],
            ],
        ];
    }

    private function alturaDoSvg(string $svg): int
    {
        preg_match('/<svg[^>]*\sheight="(\d+)"/', $svg, $m);

        return (int) $m[1];
    }

    public function test_svg_cabe_nos_limites_do_send_photo_com_1_8_20_e_25_ativos(): void
    {
        foreach ([1, 8, 20] as $n) {
            $svg = $this->banner()->svg($this->relatorio($n));

            $this->assertStringContainsString('width="1080"', $svg, "{$n} ativos");
            $this->assertLessThanOrEqual(10000, $this->alturaDoSvg($svg), "{$n} ativos");
            $this->assertLessThanOrEqual(20, $this->alturaDoSvg($svg) / 1080, "{$n} ativos");
        }

        $svg25 = $this->banner()->svg($this->relatorio(20, 5));

        $this->assertStringContainsString('+5 ativos no painel', $svg25);
        $this->assertLessThanOrEqual(10000, $this->alturaDoSvg($svg25));
        $this->assertLessThanOrEqual(20, $this->alturaDoSvg($svg25) / 1080);
    }

    public function test_svg_nao_mostra_rodape_de_ocultos_quando_cabe_tudo(): void
    {
        $svg = $this->banner()->svg($this->relatorio(8));

        $this->assertStringNotContainsString('no painel', $svg);
    }

    public function test_svg_marca_setas_de_alta_e_queda_e_esmaece_ativo_sem_cotacao(): void
    {
        $ativos = [$this->ativo(1), $this->ativo(2), $this->ativo(3, false)];

        $svg = $this->banner()->svg($this->relatorio(3, 0, $ativos));

        $this->assertStringContainsString('▲', $svg);
        $this->assertStringContainsString('▼', $svg);
        $this->assertStringContainsString('opacity="0.45"', $svg);
        $this->assertStringContainsString('sem cotação nesta coleta', $svg);
    }

    public function test_svg_escapa_textos_vindos_do_banco(): void
    {
        $ativos = [$this->ativo(1, true, ['nome' => '<b>Hack</b>'])];

        $svg = $this->banner()->svg($this->relatorio(1, 0, $ativos));

        $this->assertStringNotContainsString('<b>Hack', $svg);
        $this->assertStringContainsString('&lt;b&gt;Hack', $svg);
    }

    // A legenda da foto agora é só data e hora; o resumo que ela tinha vive no texto de fallback
    public function test_legenda_e_so_data_e_hora_do_relatorio(): void
    {
        $relatorio = $this->relatorio(1);
        $relatorio['data'] = '2026-12-01';
        $relatorio['hora'] = '19:45';

        $this->assertSame('01/12/2026 às 19:45', $this->banner()->legenda($relatorio));
    }

    public function test_legenda_nao_muda_com_o_relogio(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 08:00:00', AnaliseCarteiraService::FUSO));

        $this->assertSame('25/11/2026 às 10:00', $this->banner()->legenda($this->relatorio(1)));
    }

    public function test_texto_mantem_o_resumo_completo_e_nao_tem_token(): void
    {
        $texto = $this->banner()->texto($this->relatorio(20, 5));

        $this->assertLessThan(4096, mb_strlen($texto));
        $this->assertStringContainsString('Patrimônio:', $texto);
        $this->assertStringContainsString('Maior alta:', $texto);
        $this->assertStringContainsString('Maior queda:', $texto);
        $this->assertStringNotContainsString(self::TOKEN, $texto);
        $this->assertStringNotContainsString('api.telegram.org', $texto);
    }

    public function test_texto_mostra_a_hora_da_coleta(): void
    {
        $texto = $this->banner()->texto($this->relatorio(1));

        $this->assertStringContainsString('Coleta das 10h00', $texto);
        $this->assertStringContainsString('novembro', $texto);
    }

    public function test_texto_lista_os_ativos_e_marca_os_sem_cotacao_e_os_ocultos(): void
    {
        $ativos = [$this->ativo(1), $this->ativo(2, false)];

        $texto = $this->banner()->texto($this->relatorio(2, 5, $ativos));

        $this->assertStringContainsString('AT013', $texto);
        $this->assertStringContainsString('sem cotação nesta coleta', $texto);
        $this->assertStringContainsString('+5 ativos no painel', $texto);
    }

    public function test_png_gera_o_arquivo_com_o_nome_da_coleta(): void
    {
        $caminho = $this->banner()->png($this->relatorio(2), storage_path('app/telegram'));

        $this->assertSame('cotacoes-carteira-7.png', basename($caminho));
        $this->assertFileExists($caminho);
        $this->assertFileExists(storage_path('app/telegram/cotacoes-carteira-7.svg'));
    }

    public function test_png_com_falha_do_conversor_lanca_excecao_e_deixa_o_svg_para_conferir(): void
    {
        $this->rsvgFalha();

        try {
            $this->banner()->png($this->relatorio(2), storage_path('app/telegram'));
            $this->fail('Era esperado RuntimeException quando o rsvg-convert falha.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SVG gravado em', $e->getMessage());
        }

        $this->assertFileExists(storage_path('app/telegram/cotacoes-carteira-7.svg'));
        $this->assertFalse(File::exists(storage_path('app/telegram/cotacoes-carteira-7.png')));
    }

    // Redesenho do cartão por ativo: sem faixa de 52 semanas, mín/máx do dia só como valores
    public function test_svg_nao_tem_faixa_de_52_semanas_nem_marcador_de_preco(): void
    {
        $svg = $this->banner()->svg($this->relatorio(3));

        $this->assertStringNotContainsString('52 sem', $svg);
        $this->assertStringNotContainsString('<circle', $svg);
    }

    public function test_svg_mostra_minimo_e_maximo_do_dia_como_valores_com_rotulo(): void
    {
        $ativos = [
            $this->ativo(1, true, ['minima_dia' => 57.25, 'maxima_dia' => 61.75]),
            $this->ativo(2, true, ['minima_dia' => 40.5, 'maxima_dia' => 42.0]),
        ];

        $svg = $this->banner()->svg($this->relatorio(2, 0, $ativos));

        $this->assertSame(2, substr_count($svg, 'MÍN. DIA'));
        $this->assertSame(2, substr_count($svg, 'MÁX. DIA'));
        $this->assertStringContainsString('57,25', $svg);
        $this->assertStringContainsString('61,75', $svg);
        $this->assertStringContainsString('40,50', $svg);
        $this->assertStringContainsString('42,00', $svg);
    }

    public function test_ativo_sem_cotacao_mostra_o_aviso_no_lugar_dos_numeros_do_dia(): void
    {
        $ativos = [$this->ativo(1), $this->ativo(3, false)];

        $svg = $this->banner()->svg($this->relatorio(2, 0, $ativos));

        $this->assertStringContainsString('sem cotação nesta coleta · última 10:01', $svg);
        $this->assertSame(1, substr_count($svg, 'sem cotação nesta coleta'));
        $this->assertSame(1, substr_count($svg, 'MÍN. DIA'), 'só o ativo com cotação mostra a mínima do dia');
        $this->assertStringContainsString('opacity="0.45"', $svg);
    }

    public function test_lista_vazia_mostra_aviso_de_nenhum_ativo(): void
    {
        // Sem a lista explícita, relatorio(0) passaria por range(1, 0), que devolve [1, 0]
        $svg = $this->banner()->svg($this->relatorio(0, 0, []));

        $this->assertStringContainsString('Nenhum ativo da carteira nesta coleta.', $svg);
        $this->assertStringNotContainsString('MÍN. DIA', $svg);
    }

    public function test_mais_ativos_no_painel_no_singular_e_no_plural(): void
    {
        $this->assertStringContainsString('+1 ativo no painel', $this->banner()->svg($this->relatorio(2, 1)));
        $this->assertStringContainsString('+5 ativos no painel', $this->banner()->svg($this->relatorio(2, 5)));
        $this->assertStringNotContainsString('no painel', $this->banner()->svg($this->relatorio(2, 0)));
    }

    public function test_cartao_mostra_cotas_pm_valorizacao_e_ultimo_provento(): void
    {
        $svg = $this->banner()->svg($this->relatorio(1));

        $this->assertStringContainsString('10 cotas × PM R$ 50,00', $svg);
        $this->assertStringContainsString('▲ +20,00%', $svg);
        $this->assertStringContainsString('último provento R$ 0,50 · 01/10/2026', $svg);
    }

    public function test_cartao_sem_provento_mostra_o_aviso(): void
    {
        $ativos = [$this->ativo(1, true, ['ultimo_dividendo' => null, 'ultimo_dividendo_data' => null])];

        $svg = $this->banner()->svg($this->relatorio(1, 0, $ativos));

        $this->assertStringContainsString('sem provento registrado', $svg);
    }

    public function test_renderiza_sem_erro_com_campos_nulos(): void
    {
        $ativos = [
            $this->ativo(1, true, [
                'abertura' => null, 'minima_dia' => null, 'maxima_dia' => null,
                'volume' => null, 'volume_medio' => null,
                'dividend_yield' => null, 'preco_lucro' => null,
                'ultimo_dividendo' => null, 'ultimo_dividendo_data' => null,
                'preco_medio' => null, 'quantidade' => null, 'valorizacao_pct' => null,
                'variacao_dia_pct' => null, 'variacao_dia_reais' => null,
            ]),
            $this->ativo(2, false, [
                'capturado_em' => null, 'preco' => null, 'nome' => null, 'quantidade' => null,
                'preco_medio' => null, 'variacao_dia_pct' => null, 'variacao_dia_reais' => null,
            ]),
        ];
        $relatorio = $this->relatorio(2, 0, $ativos);
        $relatorio['totais']['variacao_dia'] = null;
        $relatorio['totais']['variacao_dia_pct'] = null;
        $relatorio['totais']['valorizacao_pct'] = null;

        $svg = $this->banner()->svg($relatorio);

        $this->assertStringContainsString('sem provento registrado', $svg);
        $this->assertStringContainsString('sem cotação nesta coleta · última —', $svg);
        $this->assertStringContainsString('—', $svg);
    }

    public function test_svg_e_xml_bem_formado_nos_cenarios_principais(): void
    {
        $cenarios = [
            'um ativo' => $this->relatorio(1),
            'oito ativos' => $this->relatorio(8),
            'vinte com ocultos' => $this->relatorio(20, 5),
            'sem ativos' => $this->relatorio(0, 0, []),
            'ativo sem cotação' => $this->relatorio(2, 0, [$this->ativo(1), $this->ativo(2, false)]),
        ];

        libxml_use_internal_errors(true);
        try {
            foreach ($cenarios as $nome => $relatorio) {
                $dom = new \DOMDocument();
                $ok = $dom->loadXML($this->banner()->svg($relatorio));
                $erros = array_map(fn ($e) => trim($e->message), libxml_get_errors());
                libxml_clear_errors();

                $this->assertTrue($ok, "SVG mal formado em '{$nome}': " . implode(' | ', $erros));
            }
        } finally {
            libxml_use_internal_errors(false);
        }
    }

    public function test_topo_e_rodape_continuam_no_banner(): void
    {
        $svg = $this->banner()->svg($this->relatorio(2, 1));

        foreach ([
            'Coleta das 10h00',
            'novembro',
            'R$ 15.000,00',
            'PATRIMÔNIO',
            'VARIAÇÃO DO DIA',
            'VS. PREÇO MÉDIO',
            ' em alta',
            ' em queda',
            '2 de 3 ativos atualizados',
            'Coleta #7 · 2 ok · 0 com falha',
            'posição pelas movimentações até hoje',
            '+1 ativo no painel',
        ] as $trecho) {
            $this->assertStringContainsString($trecho, $svg);
        }
    }
}
