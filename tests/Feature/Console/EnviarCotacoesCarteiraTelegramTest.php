<?php

namespace Tests\Feature\Console;

use App\Models\Acao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Command\Command;
use Tests\Support\CenarioCotacoesCarteira;
use Tests\TestCase;

// carteira:cotacoes-telegram ponta a ponta: coleta do banco -> banner -> Telegram (falso).
class EnviarCotacoesCarteiraTelegramTest extends TestCase
{
    use RefreshDatabase;
    use CenarioCotacoesCarteira;

    private const MARCADOR = 'telegram/cotacoes-carteira.json';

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

    private function rodar(array $opcoes = []): array
    {
        $codigo = Artisan::call('carteira:cotacoes-telegram', $opcoes);

        return [$codigo, Artisan::output()];
    }

    private function marcador(): ?array
    {
        $disco = Storage::disk('local');

        return $disco->exists(self::MARCADOR)
            ? json_decode((string) $disco->get(self::MARCADOR), true)
            : null;
    }

    private function requisicoes(string $metodo): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), '/' . $metodo))->count();
    }

    public function test_envia_uma_vez_a_coleta_concluida_de_hoje(): void
    {
        $acao = $this->ativoComPosicao(['ticker' => 'VALE3.SA', 'nome' => 'Vale S.A.']);
        $coleta = $this->coleta();
        $this->cotacao($acao);

        [$codigo] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertSame(1, $this->requisicoes('sendPhoto'));
        $this->assertSame(0, $this->requisicoes('sendMessage'));
        $this->assertSame($coleta->id, $this->marcador()['coleta_id']);
        $this->assertNotNull($this->marcador()['enviado_em']);
    }

    public function test_segunda_execucao_nao_reenvia_a_mesma_coleta(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        $this->rodar();
        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('já enviada', $saida);
        $this->assertSame(1, $this->requisicoes('sendPhoto'));
    }

    public function test_coleta_em_andamento_nao_envia(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta(['fim' => null]);
        $this->cotacao($acao);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('em andamento', $saida);
        Http::assertNothingSent();
    }

    public function test_coleta_abortada_nao_envia_e_grava_descarte(): void
    {
        $this->ativoComPosicao();
        $this->coleta(['ativos_ok' => 0, 'ativos_falha' => 1, 'erro' => 'timeout do coletor']);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('abortada', $saida);
        Http::assertNothingSent();
        $this->assertSame('abortada', $this->marcador()['descartada']);

        [, $segunda] = $this->rodar();
        $this->assertStringContainsString('já descartada', $segunda);
    }

    public function test_coleta_parcial_manual_nao_envia_e_forcar_envia(): void
    {
        $acao = $this->ativoComPosicao();
        Acao::factory()->create(['ticker' => 'ITUB4.SA']);
        $this->coleta(['ativos_ok' => 1, 'ativos_falha' => 0]);
        $this->cotacao($acao);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('cobriu 1 de 2', $saida);
        Http::assertNothingSent();

        [$forcado] = $this->rodar(['--forcar' => true]);

        $this->assertSame(Command::SUCCESS, $forcado);
        $this->assertSame(1, $this->requisicoes('sendPhoto'));
    }

    public function test_backfill_nao_entra_na_rotina_e_coleta_explicita_de_origem_outra_nao_envia(): void
    {
        $acao = $this->ativoComPosicao();
        $this->cotacao($acao);
        $backfill = $this->coleta(['origem' => 'backfill']);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('Nenhuma coleta concluída hoje', $saida);

        [$explicita, $saidaExplicita] = $this->rodar(['--coleta' => $backfill->id]);

        $this->assertSame(Command::SUCCESS, $explicita);
        $this->assertStringContainsString('é de origem backfill', $saidaExplicita);
        Http::assertNothingSent();
    }

    public function test_coleta_de_ontem_nao_envia(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta(['inicio' => '2026-11-24 10:00:00', 'fim' => '2026-11-24 10:02:00']);
        $this->cotacao($acao, ['capturado_em' => '2026-11-24 10:01:00']);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('Nenhuma coleta concluída hoje', $saida);
        Http::assertNothingSent();
    }

    public function test_feriado_sem_pregao_regular_nao_envia_e_forcar_envia(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao, ['estado_mercado' => 'FECHADO']);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('Sem pregão aberto', $saida);
        Http::assertNothingSent();

        [$forcado] = $this->rodar(['--forcar' => true]);

        $this->assertSame(Command::SUCCESS, $forcado);
        $this->assertSame(1, $this->requisicoes('sendPhoto'));
    }

    public function test_dry_run_gera_o_png_e_nao_envia_nem_grava_marcador(): void
    {
        $acao = $this->ativoComPosicao(['ticker' => 'VALE3.SA']);
        $coleta = $this->coleta();
        $this->cotacao($acao);

        [$codigo, $saida] = $this->rodar(['--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('Dry-run: nada foi enviado', $saida);
        Http::assertNothingSent();
        Storage::disk('local')->assertMissing(self::MARCADOR);
        $this->assertFileExists(storage_path("app/telegram/cotacoes-carteira-{$coleta->id}.png"));
    }

    public function test_forcar_reenvia_coleta_ja_enviada(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        $this->rodar();
        [$codigo] = $this->rodar(['--forcar' => true]);

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertSame(2, $this->requisicoes('sendPhoto'));
    }

    public function test_texto_envia_so_a_mensagem_sem_gerar_imagem(): void
    {
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        [$codigo] = $this->rodar(['--texto' => true]);

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertSame(1, $this->requisicoes('sendMessage'));
        $this->assertSame(0, $this->requisicoes('sendPhoto'));
        Process::assertNothingRan();
    }

    public function test_coleta_inexistente_ou_id_nao_numerico_retorna_invalid(): void
    {
        [$inexistente] = $this->rodar(['--coleta' => 999]);
        [$naoNumerico] = $this->rodar(['--coleta' => 'abc']);

        $this->assertSame(Command::INVALID, $inexistente);
        $this->assertSame(Command::INVALID, $naoNumerico);
        Http::assertNothingSent();
    }

    public function test_falha_do_rsvg_convert_cai_para_texto(): void
    {
        $this->rsvgFalha();
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $codigo);
        $this->assertStringContainsString('Sem imagem', $saida);
        $this->assertSame(1, $this->requisicoes('sendMessage'));
        $this->assertSame(0, $this->requisicoes('sendPhoto'));
        $this->assertNotNull($this->marcador()['enviado_em']);
    }

    public function test_tres_falhas_de_envio_param_as_tentativas_da_coleta(): void
    {
        $this->telegramFalha();
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        $codigos = [];
        for ($i = 0; $i < 3; $i++) {
            [$codigos[]] = $this->rodar();
        }

        $this->assertSame([Command::FAILURE, Command::FAILURE, Command::FAILURE], $codigos);
        $this->assertSame(3, $this->marcador()['tentativas']);

        [$quarta, $saida] = $this->rodar();

        $this->assertSame(Command::SUCCESS, $quarta);
        $this->assertStringContainsString('3 tentativas de envio falharam', $saida);
    }

    public function test_telegram_nao_configurado_retorna_failure(): void
    {
        config(['services.telegram.token' => null]);
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        [$codigo, $saida] = $this->rodar();

        $this->assertSame(Command::FAILURE, $codigo);
        $this->assertStringContainsString('Telegram não configurado', $saida);
        Http::assertNothingSent();
    }

    public function test_token_e_url_do_telegram_nao_vazam_para_saida_nem_log(): void
    {
        $capturados = [];
        Log::shouldReceive('emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log')
            ->andReturnUsing(function (...$args) use (&$capturados) {
                $capturados[] = json_encode($args);
            });

        $this->telegramFalha();
        $acao = $this->ativoComPosicao();
        $this->coleta();
        $this->cotacao($acao);

        [, $saida] = $this->rodar();

        $tudo = $saida . implode("\n", $capturados);
        $this->assertNotEmpty($capturados);
        $this->assertStringNotContainsString(self::TOKEN, $tudo);
        $this->assertStringNotContainsString('api.telegram.org', $tudo);
    }
}
