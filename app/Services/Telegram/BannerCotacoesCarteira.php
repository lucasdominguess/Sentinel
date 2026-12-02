<?php

namespace App\Services\Telegram;

use App\Services\AnaliseCarteiraService;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Banner das cotações da carteira na última coleta (CotacoesCarteiraService::relatorio):
 * SVG desenhado em resources/views/telegram/cotacoes-carteira.blade.php, PNG pelo
 * rsvg-convert, legenda da foto e texto de fallback. Os formatadores vêm do BannerAnalise
 * (métodos públicos), sem alterar a classe da rotina de análise.
 */
class BannerCotacoesCarteira
{
    // Chaves do contrato que a view recebe (as demais do relatório não entram nela)
    private const CHAVES_VIEW = ['coleta', 'data', 'hora', 'totais', 'ativos', 'ocultos'];

    public function __construct(
        private BannerAnalise $formato,
    ) {}

    // O relatório já chega ordenado e cortado em CotacoesCarteiraService::MAX_LINHAS
    public function svg(array $relatorio): string
    {
        return trim(view('telegram.cotacoes-carteira', Arr::only($relatorio, self::CHAVES_VIEW))->render());
    }

    /**
     * Grava SVG e PNG em $pasta e devolve o caminho do PNG. Lança RuntimeException se o
     * conversor não estiver instalado ou falhar (o SVG fica gravado para conferência).
     */
    public function png(array $relatorio, string $pasta): string
    {
        File::ensureDirectoryExists($pasta);
        $nome = "cotacoes-carteira-{$relatorio['coleta']['id']}";
        $svg = "{$pasta}/{$nome}.svg";
        $png = "{$pasta}/{$nome}.png";

        File::put($svg, $this->svg($relatorio));
        File::delete($png);

        try {
            $resultado = Process::timeout(60)->run([config('services.telegram.rsvg'), '--format=png', "--output={$png}", $svg]);
        } catch (Throwable $e) {
            throw new RuntimeException("Não foi possível executar o rsvg-convert (instale o pacote librsvg2-bin ou ajuste RSVG_CONVERT_BIN). SVG gravado em {$svg}. " . $e->getMessage());
        }

        if (!$resultado->successful() || !is_file($png)) {
            $erro = trim($resultado->errorOutput()) ?: "código {$resultado->exitCode()}";
            throw new RuntimeException("rsvg-convert falhou ({$erro}). SVG gravado em {$svg}.");
        }

        return $png;
    }

    // Legenda da foto: só a data e a hora da coleta que o banner mostra (já no horário da B3)
    public function legenda(array $relatorio): string
    {
        $dataHora = Carbon::createFromFormat('!Y-m-d H:i', "{$relatorio['data']} {$relatorio['hora']}", AnaliseCarteiraService::FUSO);

        return htmlspecialchars($dataHora->format(BannerAnalise::FORMATO_DATA_HORA), ENT_NOQUOTES);
    }

    // Resumo em HTML do Telegram (valores escapados), cabeçalho do texto de fallback
    private function resumo(array $relatorio): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_NOQUOTES);
        $t = $relatorio['totais'];

        $linhas = [
            '<b>Sentinel · Carteira ao vivo</b> — ' . $e($this->titulo($relatorio)),
            'Patrimônio: <b>' . $e('R$ ' . $this->formato->brl($t['patrimonio'])) . '</b>',
        ];

        if ($t['variacao_dia'] !== null) {
            $linhas[] = 'Dia: ' . $e($this->formato->rs($t['variacao_dia']))
                . ($t['variacao_dia_pct'] !== null ? ' (' . $e($this->formato->pct($t['variacao_dia_pct'])) . ')' : '');
        }

        $destaques = [];
        foreach (['alta' => 'Maior alta', 'queda' => 'Maior queda'] as $k => $rotulo) {
            if ($d = $relatorio['destaques'][$k] ?? null) {
                $destaques[] = "{$rotulo}: " . $e($this->formato->ticker($d['ticker']) . ' ' . $this->formato->pct($d['variacao_dia_pct']));
            }
        }
        if ($destaques) {
            $linhas[] = implode(' · ', $destaques);
        }

        if ($t['atualizados'] < $t['total']) {
            $linhas[] = $e("{$t['atualizados']} de {$t['total']} ativos atualizados nesta coleta");
        }

        // No máximo 5 linhas curtas (~300 caracteres); não corta aqui porque um corte no meio
        // quebraria o HTML
        return implode("\n", $linhas);
    }

    // Mensagem de texto quando não há imagem (conversor ausente ou falhou)
    public function texto(array $relatorio): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_NOQUOTES);
        $linhas = [$this->resumo($relatorio), ''];

        foreach ($relatorio['ativos'] as $a) {
            $variacao = $a['variacao_dia_pct'] !== null ? $this->formato->pct($a['variacao_dia_pct']) : '—';
            $preco = $a['preco'] !== null ? 'R$ ' . $this->formato->brl($a['preco']) : '—';
            $posicao = $a['variacao_dia_reais'] !== null ? ' · ' . $this->formato->rs($a['variacao_dia_reais']) : '';
            $aviso = $a['atualizado'] ? '' : ' · sem cotação nesta coleta';

            $linhas[] = '<b>' . $e($this->formato->ticker($a['ticker'])) . '</b> ' . $e("{$preco} · {$variacao}{$posicao}{$aviso}");
        }

        if ($relatorio['ocultos'] > 0) {
            $linhas[] = $e("+{$relatorio['ocultos']} " . ($relatorio['ocultos'] === 1 ? 'ativo' : 'ativos') . ' no painel');
        }

        return implode("\n", $linhas);
    }

    // "Coleta das 14h30 · quinta, 27 de novembro"
    public function titulo(array $relatorio): string
    {
        $dia = Carbon::parse($relatorio['data'], AnaliseCarteiraService::FUSO)->locale('pt_BR')->isoFormat('dddd, D [de] MMMM');

        return 'Coleta das ' . str_replace(':', 'h', $relatorio['hora']) . ' · ' . $dia;
    }
}
