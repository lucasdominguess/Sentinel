<?php

namespace App\Services\Telegram;

use App\Services\AnaliseCarteiraService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Banner da análise (AnaliseCarteiraService::analise) para o Telegram: SVG desenhado em
 * Blade (resources/views/telegram/banner.blade.php), convertido em PNG pelo rsvg-convert,
 * e a legenda em texto que acompanha a foto (e serve de fallback se a imagem falhar).
 */
class BannerAnalise
{
    public const LARGURA = 1080;
    public const MAX_LINHAS = 18;
    public const FORMATO_DATA_HORA = 'd/m/Y \à\s H:i';

    private ?string $geradoEm = null;

    public function svg(array $analise): string
    {
        return trim(view('telegram.banner', [
            'a' => $analise,
            'f' => $this,
            'linhas' => array_slice($analise['ativos'], 0, self::MAX_LINHAS),
            'ocultos' => max(count($analise['ativos']) - self::MAX_LINHAS, 0),
            'titulo' => $this->titulo($analise),
            'subtitulo' => $this->subtitulo($analise),
            'geradoEm' => $this->geradoEm(),
        ])->render());
    }

    /**
     * Grava SVG e PNG em $pasta e devolve o caminho do PNG. Lança RuntimeException se o
     * conversor não estiver instalado ou falhar (o SVG fica gravado para conferência).
     */
    public function png(array $analise, string $pasta): string
    {
        File::ensureDirectoryExists($pasta);
        $nome = "analise-{$analise['periodo']}-{$analise['ate']}";
        $svg = "{$pasta}/{$nome}.svg";
        $png = "{$pasta}/{$nome}.png";

        File::put($svg, $this->svg($analise));
        File::delete($png);

        try {
            $resultado = Process::timeout(60)->run([config('services.telegram.rsvg'), '--format=png', "--output={$png}", $svg]);
        } catch (Throwable $e) {
            throw new RuntimeException('Não foi possível executar o rsvg-convert (instale o pacote librsvg2-bin ou ajuste RSVG_CONVERT_BIN): ' . $e->getMessage());
        }

        if (!$resultado->successful() || !is_file($png)) {
            $erro = trim($resultado->errorOutput()) ?: "código {$resultado->exitCode()}";
            throw new RuntimeException("rsvg-convert falhou ({$erro}). SVG gravado em {$svg}.");
        }

        return $png;
    }

    // Legenda da foto: só a data e a hora do relatório, as mesmas do rodapé "Gerado em" do banner
    public function legenda(array $analise): string
    {
        return htmlspecialchars($this->geradoEm(), ENT_NOQUOTES);
    }

    // Resumo em HTML do Telegram (valores escapados), cabeçalho do texto de fallback
    private function resumo(array $analise): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_NOQUOTES);
        $t = $analise['totais'];

        $linhas = [
            '<b>Sentinel · Análise ' . $e(Str::lower($analise['rotulo'])) . '</b> — ' . $e($this->titulo($analise)),
            'Resultado: <b>' . $e($this->rs($t['ganho'])) . '</b>' . ($t['rentabilidade'] !== null ? ' (' . $e($this->pct($t['rentabilidade'])) . ')' : ''),
            'Patrimônio: ' . $e('R$ ' . $this->brl($t['patrimonio'])),
            'Vs. preço médio: ' . $e($this->rs($t['valorizacao'])) . ($t['valorizacao_pct'] !== null ? ' (' . $e($this->pct($t['valorizacao_pct'])) . ')' : ''),
        ];

        if (abs($t['aportes']) > 0.004 || abs($t['resgates']) > 0.004) {
            $linhas[] = 'Compras ' . $e('R$ ' . $this->brl($t['aportes'])) . ' · vendas ' . $e('R$ ' . $this->brl($t['resgates']));
        }

        foreach (['altas' => 'Altas', 'quedas' => 'Quedas'] as $k => $rotulo) {
            if ($analise['destaques'][$k]) {
                $itens = array_map(fn ($a) => $e($this->ticker($a['ticker']) . ' ' . $this->pct($a['ganho_pct'])), $analise['destaques'][$k]);
                $linhas[] = "{$rotulo}: " . implode(' · ', $itens);
            }
        }

        return implode("\n", $linhas);
    }

    // Mensagem de texto quando não há imagem (conversor ausente ou falhou)
    public function texto(array $analise): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_NOQUOTES);
        $linhas = [$this->resumo($analise), ''];

        foreach ($analise['ativos'] as $a) {
            $linhas[] = '<b>' . $e($this->ticker($a['ticker'])) . '</b> ' . $e(($a['ganho_pct'] !== null ? $this->pct($a['ganho_pct']) : '—') . ' · ' . $this->rs($a['ganho']))
                . ($a['valorizacao_pct'] !== null ? ' · PM ' . $e($this->pct($a['valorizacao_pct'])) : '');
        }

        return implode("\n", $linhas);
    }

    // Fixado na primeira chamada: legenda() e svg() rodam em momentos diferentes do comando
    // e precisam mostrar o mesmo minuto
    private function geradoEm(): string
    {
        return $this->geradoEm ??= Carbon::now(AnaliseCarteiraService::FUSO)->format(self::FORMATO_DATA_HORA);
    }

    public function titulo(array $a): string
    {
        $d = fn ($s) => Carbon::parse($s)->locale('pt_BR');

        return match ($a['periodo']) {
            'semana' => 'Semana ' . $d($a['de'])->format('d/m') . ' – ' . $d($a['fim'])->format('d/m/Y'),
            'mes' => Str::ucfirst($d($a['de'])->isoFormat('MMMM [de] YYYY')),
            default => Str::ucfirst($d($a['pregao'] ?? $a['data'])->isoFormat('dddd, D [de] MMMM [de] YYYY')),
        };
    }

    public function subtitulo(array $a): string
    {
        $br = fn ($s) => Carbon::parse($s)->format('d/m/Y');

        if ($a['periodo'] === 'dia') {
            return $a['base'] ? 'Fechamento do pregão comparado ao de ' . $br($a['base']) : 'Primeiro pregão da carteira';
        }

        $texto = $br($a['de']) . ' a ' . $br($a['pregao']) . ' · ' . $a['pregoes'] . ' ' . ($a['pregoes'] === 1 ? 'pregão' : 'pregões');

        return $a['ate'] < $a['fim'] ? "{$texto} · período em andamento" : $texto;
    }

    // ---- formatação (mesmas regras das telas: sinal pelo valor exibido) ----

    // "VALE3.SA" → "VALE3" (o sufixo da bolsa só ocupa espaço no banner)
    public function ticker(?string $t): string
    {
        return $t && str_contains($t, '.') ? Str::beforeLast($t, '.') : (string) $t;
    }

    public function brl(?float $v): string
    {
        return number_format(abs((float) $v), 2, ',', '.');
    }

    public function tom(?float $v, int $casas = 2): string
    {
        $r = round((float) $v, $casas);

        return $r > 0 ? 'up' : ($r < 0 ? 'down' : 'flat');
    }

    public function rs(?float $v): string
    {
        return ['up' => '+', 'down' => '−', 'flat' => ''][$this->tom($v)] . 'R$ ' . $this->brl($v);
    }

    public function pct(?float $v): string
    {
        return ['up' => '▲ ', 'down' => '▼ ', 'flat' => ''][$this->tom($v)] . number_format(abs((float) $v), 2, ',', '.') . '%';
    }
}
