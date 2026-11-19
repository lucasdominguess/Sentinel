<?php

namespace App\Services;

use App\Contracts\Repositories\CotacaoDiariaRepositoryInterface;
use App\Contracts\Services\AnaliseCarteiraServiceInterface;
use App\Contracts\Services\CarteiraServiceInterface;
use App\Contracts\Services\MovimentacaoServiceInterface;
use Illuminate\Support\Carbon;

/**
 * Análise da carteira por período (dia, semana, mês) — a mesma que vai no banner do
 * Telegram. Não calcula nada novo: o resultado do período vem de CarteiraService::evolucao()
 * (ganho de mercado e TWR, descontando compras/vendas) e o acumulado contra o preço médio
 * vem das posições (MovimentacaoService::posicoes / fotoDoDia).
 *
 * Períodos fechados: a semana é de segunda a sexta e o mês do dia 1 ao último dia. Pedido
 * no meio do período, vai do início até a data (semana/mês em andamento).
 */
class AnaliseCarteiraService implements AnaliseCarteiraServiceInterface
{
    // O Laravel roda em UTC; o pregão e o agendamento seguem o relógio da B3
    public const FUSO = 'America/Sao_Paulo';

    public const PERIODOS = [
        'dia' => 'Diária',
        'semana' => 'Semanal',
        'mes' => 'Mensal',
    ];

    private const DESTAQUES = 3;

    public function __construct(
        private CarteiraServiceInterface $carteira,
        private MovimentacaoServiceInterface $movimentacoes,
        private CotacaoDiariaRepositoryInterface $fechamentos,
    ) {}

    public static function hoje(): string
    {
        return Carbon::now(self::FUSO)->toDateString();
    }

    /**
     * Intervalo do período que contém $data: ['de', 'ate', 'fim'] — `fim` é o último dia
     * do período fechado (sexta / último do mês) e `ate` é min(fim, $data).
     */
    public function intervalo(string $periodo, string $data): array
    {
        $d = Carbon::parse($data);

        [$de, $fim] = match ($periodo) {
            'semana' => [$d->copy()->startOfWeek(Carbon::MONDAY), $d->copy()->startOfWeek(Carbon::MONDAY)->addDays(4)],
            'mes' => [$d->copy()->startOfMonth(), $d->copy()->endOfMonth()],
            default => [$d->copy(), $d->copy()],
        };

        return [
            'de' => $de->toDateString(),
            'ate' => min($fim->toDateString(), $d->toDateString()),
            'fim' => $fim->toDateString(),
        ];
    }

    public function analise(string $periodo, ?string $data = null): array
    {
        $periodo = isset(self::PERIODOS[$periodo]) ? $periodo : 'dia';
        $data ??= self::hoje();

        // Dia sem pregão (fim de semana, feriado): a análise diária é a do último pregão antes
        if ($periodo === 'dia') {
            $data = $this->ultimoPregao($data) ?? $data;
        }

        $intervalo = $this->intervalo($periodo, $data);
        $evolucao = $this->carteira->evolucao($intervalo['de'], $intervalo['ate']);
        $r = $evolucao['resumo'];

        $vazio = [
            'periodo' => $periodo,
            'rotulo' => self::PERIODOS[$periodo],
            'data' => $data,
            'vazio' => true,
        ] + $intervalo + ['pregao' => null, 'base' => null, 'pregoes' => 0, 'totais' => null, 'ativos' => [], 'destaques' => ['altas' => [], 'quedas' => []]];

        if (!$r || $r['pregoes'] === 0) {
            return $vazio;
        }

        $pregao = collect($evolucao['pontos'])->reject(fn ($p) => $p['base'])->last()['data'];

        // Mesma regra de "Meus ativos": no dia de hoje vale a última cotação; antes, o fechamento
        $posicoes = collect($pregao === self::hoje()
            ? $this->movimentacoes->posicoes()
            : $this->carteira->fotoDoDia($pregao)['posicoes'])
            ->keyBy('acao_id');

        $ativos = $this->ativos($evolucao['ativos'], $posicoes);

        $investido = round((float) $posicoes->sum('total_investido'), 2);
        $atual = round((float) $posicoes->sum(fn ($p) => $p['valor_atual'] ?? $p['total_investido']), 2);
        $valorizacao = round($atual - $investido, 2);

        return [
            'periodo' => $periodo,
            'rotulo' => self::PERIODOS[$periodo],
            'data' => $data,
            'vazio' => false,
            'de' => $evolucao['de'],
            'ate' => $intervalo['ate'],
            'fim' => $intervalo['fim'],
            'pregao' => $pregao,
            'base' => $evolucao['base'],
            'pregoes' => $r['pregoes'],
            'totais' => [
                'patrimonio' => $r['valor_final'],
                'valor_inicial' => $r['valor_inicial'],
                'ganho' => $r['ganho'],
                'rentabilidade' => $r['rentabilidade'],
                'aportes' => $r['aportes'],
                'resgates' => $r['resgates'],
                'fluxo' => $r['fluxo'],
                'realizado' => $r['realizado'],
                'investido' => $investido,
                'valorizacao' => $valorizacao,
                'valorizacao_pct' => $investido > 0 ? $valorizacao / $investido * 100 : null,
            ],
            'ativos' => $ativos,
            'destaques' => $this->destaques($ativos),
        ];
    }

    // Ganho no período (evolução) + posição contra o preço médio, por ativo.
    // Ativo vendido por inteiro no período aparece só com o ganho (quantidade 0).
    private function ativos(array $doPeriodo, $posicoes): array
    {
        $linhas = [];

        foreach ($doPeriodo as $a) {
            $p = $posicoes[$a['acao_id']] ?? null;
            $linhas[] = [
                'acao_id' => $a['acao_id'],
                'ticker' => $a['ticker'],
                'nome' => $a['nome'],
                'tipo' => $a['tipo'],
                'ganho' => $a['ganho'],
                'ganho_pct' => $a['ganho_pct'],
                'aportes' => $a['aportes'],
                'resgates' => $a['resgates'],
                'realizado' => $a['realizado'],
                'quantidade' => $p['quantidade'] ?? 0,
                'preco_medio' => $p['preco_medio'] ?? null,
                'preco' => $p['preco_atual'] ?? null,
                'valor' => $p['valor_atual'] ?? ($p['total_investido'] ?? 0.0),
                'investido' => $p['total_investido'] ?? 0.0,
                'valorizacao' => $p['valorizacao_reais'] ?? null,
                'valorizacao_pct' => $p['valorizacao_pct'] ?? null,
            ];
        }

        usort($linhas, fn ($x, $y) => ($y['ganho_pct'] ?? -INF) <=> ($x['ganho_pct'] ?? -INF));

        return $linhas;
    }

    private function destaques(array $ativos): array
    {
        $com = array_filter($ativos, fn ($a) => $a['ganho_pct'] !== null);
        $altas = array_filter($com, fn ($a) => round($a['ganho_pct'], 2) > 0);
        $quedas = array_reverse(array_filter($com, fn ($a) => round($a['ganho_pct'], 2) < 0));

        return [
            'altas' => array_slice(array_values($altas), 0, self::DESTAQUES),
            'quedas' => array_slice(array_values($quedas), 0, self::DESTAQUES),
        ];
    }

    private function ultimoPregao(string $ate): ?string
    {
        $pregoes = $this->fechamentos->pregoes(Carbon::parse($ate)->subDays(20)->toDateString(), $ate);

        return end($pregoes) ?: null;
    }
}
