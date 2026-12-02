<?php

namespace Tests\Support;

use App\Models\Acao;
use App\Models\Coleta;
use App\Models\Cotacao;
use App\Models\Movimentacao;
use App\Services\AnaliseCarteiraService;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

// Cenário compartilhado dos testes de carteira:cotacoes-telegram. Tudo que sai do processo
// é falsificado: HTTP do Telegram, rsvg-convert e o disco `local`. Os PNG/SVG vão para uma
// pasta temporária, nunca para storage/app do projeto.
//
// Horários gravados como o coletor grava (sem fuso): a coleta 13:00–13:02 em UTC-label
// é 10:00 na B3, então cai no dia 2026-11-25 de Brasília.
trait CenarioCotacoesCarteira
{
    protected const AGORA = '2026-11-25 15:30:00';

    protected const TOKEN = 'SEGREDO-TOKEN-123';

    private string $pastaTemporaria;

    // Um único stub do Telegram que lê este estado: Http::fake() chamado de novo não troca o
    // anterior (o primeiro stub que casa vence), então a troca é feita aqui
    private int $statusTelegram = 200;

    protected function prepararCenario(): void
    {
        Carbon::setTestNow(Carbon::parse(self::AGORA, AnaliseCarteiraService::FUSO));

        $this->pastaTemporaria = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sentinel-cotacoes-' . uniqid();
        $this->app->useStoragePath($this->pastaTemporaria);
        File::ensureDirectoryExists(storage_path('app/telegram'));

        Storage::fake('local');
        Http::preventStrayRequests();
        Process::preventStrayProcesses();

        config([
            'services.telegram.token' => self::TOKEN,
            'services.telegram.chat_id' => '-100123',
        ]);

        Http::fake(fn () => $this->statusTelegram === 200
            ? Http::response(['ok' => true, 'result' => []], 200)
            : Http::response(['ok' => false, 'description' => 'Internal error'], 500));

        $this->rsvgOk();
    }

    protected function encerrarCenario(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->pastaTemporaria);
    }

    protected function telegramOk(): void
    {
        $this->statusTelegram = 200;
    }

    protected function telegramFalha(): void
    {
        $this->statusTelegram = 500;
    }

    // Simula o rsvg-convert gravando o PNG no caminho pedido em --output=
    protected function rsvgOk(): void
    {
        Process::fake(function ($processo) {
            $argumentos = (fn () => $this->command)->call($processo);

            foreach ((array) $argumentos as $argumento) {
                if (str_starts_with((string) $argumento, '--output=')) {
                    File::put(substr((string) $argumento, strlen('--output=')), 'PNG');
                }
            }

            return new FakeProcessResult(exitCode: 0);
        });
    }

    protected function rsvgFalha(): void
    {
        Process::fake(fn () => new FakeProcessResult(exitCode: 1, errorOutput: 'rsvg-convert: erro simulado'));
    }

    // Ativo com posição aberta: compra de $cotas em $dataCompra (antes do pregão de hoje)
    protected function ativoComPosicao(array $atributos = [], float $preco = 50, int $cotas = 10, string $dataCompra = '2026-11-10'): Acao
    {
        $acao = Acao::factory()->create($atributos);

        Movimentacao::factory()->create([
            'acao_id' => $acao->id,
            'tipo' => 'compra',
            'preco' => $preco,
            'quantidade' => $cotas,
            'total' => round($preco * $cotas, 2),
            'data' => $dataCompra,
        ]);

        return $acao;
    }

    // Coleta concluída de hoje (10:00–10:02 em Brasília), cobrindo todos os ativos monitorados
    protected function coleta(array $atributos = []): Coleta
    {
        return Coleta::create(array_merge([
            'origem' => 'coleta',
            'inicio' => '2026-11-25 10:00:00',
            'fim' => '2026-11-25 10:02:00',
            'ativos_ok' => Acao::query()->where('ativo', true)->count(),
            'ativos_falha' => 0,
            'registros' => 0,
            'erro' => null,
        ], $atributos));
    }

    // Cotação dentro da janela da coleta padrão, em pregão REGULAR
    protected function cotacao(Acao $acao, array $atributos = []): Cotacao
    {
        return Cotacao::create(array_merge([
            'acao_id' => $acao->id,
            'preco' => 60,
            'fechamento_anterior' => 58,
            'variacao_dia_pct' => 3.45,
            'abertura' => 58.5,
            'minima_dia' => 58,
            'maxima_dia' => 61,
            'minima_52s' => 40,
            'maxima_52s' => 70,
            'volume' => 1000,
            'volume_medio' => 800,
            'dividend_yield' => 5.5,
            'preco_lucro' => 9.2,
            'estado_mercado' => 'REGULAR',
            'capturado_em' => '2026-11-25 10:01:00',
        ], $atributos));
    }
}
