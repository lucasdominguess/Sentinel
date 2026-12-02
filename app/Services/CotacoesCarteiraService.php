<?php

namespace App\Services;

use App\Contracts\Repositories\ColetaRepositoryInterface;
use App\Contracts\Repositories\CotacaoRepositoryInterface;
use App\Contracts\Repositories\EnvioCotacoesRepositoryInterface;
use App\Contracts\Services\CotacoesCarteiraServiceInterface;
use App\Contracts\Services\MovimentacaoServiceInterface;
use App\DTOs\ColetaResponseDTO;
use App\DTOs\CotacaoCarteiraResponseDTO;
use App\Models\Coleta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Cotações da carteira na última coleta, para o Telegram (carteira:cotacoes-telegram).
 * Só lê: o disparo vem do log `coletas` que o coletor grava, a posição vem das
 * movimentações (MovimentacaoService::posicoes com os preços da coleta) e o único estado
 * próprio é o marcador da última coleta tratada (EnvioCotacoesRepository).
 */
class CotacoesCarteiraService implements CotacoesCarteiraServiceInterface
{
    public const ORIGEM = 'coleta';
    public const MAX_LINHAS = 20;
    public const MAX_TENTATIVAS = 3;

    public function __construct(
        private ColetaRepositoryInterface $coletas,
        private CotacaoRepositoryInterface $cotacoes,
        private EnvioCotacoesRepositoryInterface $envios,
        private MovimentacaoServiceInterface $movimentacoes,
    ) {}

    public function coletaPendente(bool $forcar = false, ?int $coletaId = null): ?ColetaResponseDTO
    {
        $situacao = $this->situacao($forcar, $coletaId);

        return $situacao['motivo'] === 'pendente' ? $situacao['coleta'] : null;
    }

    /**
     * ['motivo' => string, 'coleta' => ?ColetaResponseDTO, 'mensagem' => string]. Motivos:
     * pendente, nao_encontrada, em_andamento, origem, sem_coleta, enviada, descartada,
     * desistiu, abortada, parcial, carteira_vazia, feriado.
     * --forcar ignora o marcador, a cobertura (parcial) e o pregão (feriado).
     */
    public function situacao(bool $forcar = false, ?int $coletaId = null): array
    {
        $hoje = AnaliseCarteiraService::hoje();

        if ($coletaId !== null) {
            $coleta = $this->coletas->porId($coletaId);
            if (!$coleta) {
                return $this->resultado('nao_encontrada', null, "Coleta {$coletaId} não encontrada.");
            }
        } else {
            // Coleta de hoje ainda gravando: o minuto seguinte resolve (não dorme esperando)
            $ultima = $this->coletas->ultima();
            if ($ultima && $ultima->fim === null && $ultima->origem === self::ORIGEM && $this->dataDe($ultima) === $hoje) {
                return $this->resultado('em_andamento', $ultima, "Coleta #{$ultima->id} em andamento — aguardando terminar.");
            }

            $coleta = $this->coletas->ultimaConcluida(self::ORIGEM);
            if (!$coleta || $this->dataDe($coleta) !== $hoje) {
                return $this->resultado('sem_coleta', $coleta, "Nenhuma coleta concluída hoje ({$hoje}).");
            }
        }

        if ($coleta->fim === null) {
            return $this->resultado('em_andamento', $coleta, "Coleta #{$coleta->id} ainda não terminou.");
        }
        if ($coleta->origem !== self::ORIGEM) {
            return $this->resultado('origem', $coleta, "Coleta #{$coleta->id} é de origem {$coleta->origem}, não da rotina de coleta.");
        }

        if (!$forcar && ($motivo = $this->jaTratada($coleta->id))) {
            return $this->resultado($motivo, $coleta, match ($motivo) {
                'enviada' => "Coleta #{$coleta->id} já enviada.",
                'descartada' => "Coleta #{$coleta->id} já descartada.",
                default => "Coleta #{$coleta->id}: " . self::MAX_TENTATIVAS . ' tentativas de envio falharam; aguardando a próxima coleta.',
            });
        }

        if ($coleta->erro !== null && (int) $coleta->ativos_ok === 0) {
            return $this->resultado('abortada', $coleta, "Coleta #{$coleta->id} abortada sem nenhum ativo ({$coleta->erro}).");
        }

        // Execução manual de poucos tickers também tem origem `coleta`
        $monitorados = $this->cotacoes->ativosMonitorados();
        $cobertos = (int) $coleta->ativos_ok + (int) $coleta->ativos_falha;
        if (!$forcar && $cobertos < $monitorados) {
            return $this->resultado('parcial', $coleta, "Coleta #{$coleta->id} cobriu {$cobertos} de {$monitorados} ativos monitorados (execução manual) — não envia.");
        }

        $data = $this->dataDe($coleta);
        $carteira = $this->idsDaCarteira($data);
        if (!$carteira) {
            return $this->resultado('carteira_vazia', $coleta, "Nenhum ativo com posição aberta em {$data}.");
        }

        // Feriado (o Yahoo devolve o último pregão) e coleta antes da abertura: sem REGULAR no dia
        if (!$forcar && !$this->cotacoes->houvePregao($carteira, $data)) {
            return $this->resultado('feriado', $coleta, "Sem pregão aberto em {$data} (feriado ou antes da abertura) — não envia.");
        }

        return $this->resultado('pendente', $coleta, "Coleta #{$coleta->id} pronta para envio.");
    }

    public function relatorio(int $coletaId): array
    {
        $coleta = $this->coletas->porId($coletaId) ?? throw new RuntimeException("Coleta {$coletaId} não encontrada.");
        if ($coleta->fim === null) {
            throw new RuntimeException("Coleta {$coletaId} ainda não terminou.");
        }

        $inicio = CotacaoCarteiraResponseDTO::horaB3($coleta->inicio);
        $data = $inicio->toDateString();
        $carteira = $this->idsDaCarteira($data);

        // Janela da coleta com os valores do próprio banco (sem conversão de fuso)
        $daColeta = $this->cotacoes->daColeta($carteira, $this->bruto($coleta->inicio), $this->bruto($coleta->fim));
        $faltando = array_values(array_diff($carteira, $daColeta->keys()->all()));
        $anteriores = $this->cotacoes->ultimasConhecidas($faltando, $this->bruto($coleta->fim));

        $mercado = $daColeta->union($anteriores)
            ->map(fn ($c) => CotacaoCarteiraResponseDTO::fromModel($c)->toArray());

        // Mesma regra de "Meus ativos", com o preço da coleta (ou o último conhecido)
        $precos = $mercado->map(fn ($m) => [
            'preco' => $m['preco'],
            'anterior' => $m['fechamento_anterior'],
            'data' => $m['capturado_em'] ? substr($m['capturado_em'], 0, 10) : null,
        ])->all();

        $posicoes = $this->movimentacoes->posicoes($data, $precos);

        $ativos = $posicoes
            ->map(fn ($p) => $this->linha($p, $mercado[$p['acao_id']] ?? null, $daColeta->has($p['acao_id'])))
            ->sort(fn ($a, $b) => $this->ordem($a) <=> $this->ordem($b))
            ->values();

        $dto = ColetaResponseDTO::fromModel($coleta);

        return [
            'coleta' => [
                'id' => $coleta->id,
                'inicio' => $inicio->format('Y-m-d H:i:s'),
                'fim' => CotacaoCarteiraResponseDTO::horaB3($coleta->fim)->format('Y-m-d H:i:s'),
                'ativos_ok' => $dto->ativosOk,
                'ativos_falha' => $dto->ativosFalha,
                'com_falha' => $dto->comFalha,
            ],
            'data' => $data,
            'hora' => $inicio->format('H:i'),
            'totais' => $this->totais($posicoes, $ativos),
            'ativos' => $ativos->take(self::MAX_LINHAS)->map(fn ($a) => array_diff_key($a, ['_base' => 0]))->all(),
            'ocultos' => max($ativos->count() - self::MAX_LINHAS, 0),
            // Fora do contrato da view: maior alta e maior queda entre TODOS os ativos
            // atualizados (o corte em 20 pode esconder as maiores quedas), para a legenda
            'destaques' => $this->destaques($ativos),
        ];
    }

    public function registrarEnvio(int $coletaId, bool $sucesso): void
    {
        $marcador = $this->envios->ultimo();
        if ($this->maisNovo($marcador, $coletaId)) {
            return;
        }

        $tentativas = ($marcador && (int) ($marcador['coleta_id'] ?? 0) === $coletaId ? (int) ($marcador['tentativas'] ?? 0) : 0) + 1;

        $this->envios->salvar([
            'coleta_id' => $coletaId,
            'tentativas' => $tentativas,
            'enviado_em' => $sucesso ? Carbon::now(AnaliseCarteiraService::FUSO)->toIso8601String() : null,
        ]);

        if (!$sucesso && $tentativas >= self::MAX_TENTATIVAS) {
            Log::error('carteira:cotacoes-telegram: desistindo da coleta após ' . self::MAX_TENTATIVAS . ' falhas de envio.', ['coleta_id' => $coletaId]);
        }
    }

    // Coleta que nunca vai sair (ex.: abortada): grava como tratada para não reavaliar e
    // logar a cada minuto
    public function registrarDescarte(int $coletaId, string $motivo): void
    {
        if ($this->maisNovo($this->envios->ultimo(), $coletaId)) {
            return;
        }

        $this->envios->salvar([
            'coleta_id' => $coletaId,
            'tentativas' => 0,
            'enviado_em' => null,
            'descartada' => $motivo,
        ]);
    }

    private function resultado(string $motivo, ?Coleta $coleta, string $mensagem): array
    {
        return [
            'motivo' => $motivo,
            'coleta' => $coleta ? ColetaResponseDTO::fromModel($coleta) : null,
            'mensagem' => $mensagem,
        ];
    }

    private function jaTratada(int $coletaId): ?string
    {
        $marcador = $this->envios->ultimo();
        if (!$marcador || (int) ($marcador['coleta_id'] ?? 0) !== $coletaId) {
            return null;
        }

        return match (true) {
            !empty($marcador['enviado_em']) => 'enviada',
            !empty($marcador['descartada']) => 'descartada',
            (int) ($marcador['tentativas'] ?? 0) >= self::MAX_TENTATIVAS => 'desistiu',
            default => null,
        };
    }

    // Um envio manual (--coleta de uma coleta antiga) não pode apagar o marcador da mais nova
    private function maisNovo(?array $marcador, int $coletaId): bool
    {
        return $marcador && (int) ($marcador['coleta_id'] ?? 0) > $coletaId;
    }

    // Data da coleta no fuso da B3 (as coletas vão de 10h a 19h30, mesma data em UTC)
    private function dataDe(Coleta $coleta): string
    {
        return CotacaoCarteiraResponseDTO::horaB3($coleta->inicio)->toDateString();
    }

    // Valor gravado no banco, sem conversão, para comparar com outras colunas do banco
    private function bruto(Carbon $momento): string
    {
        return $momento->format('Y-m-d H:i:s');
    }

    // Ativos com posição aberta na data (sem preço: a consolidação só precisa das cotas)
    private function idsDaCarteira(string $data): array
    {
        return $this->movimentacoes->posicoes($data, [])->pluck('acao_id')->all();
    }

    private function linha(array $p, ?array $m, bool $atualizado): array
    {
        return [
            'ticker' => (string) $p['ticker'],
            'nome' => $p['nome'],
            'tipo' => $p['tipo'],
            'quantidade' => $p['quantidade'],
            'preco_medio' => $p['preco_medio'],
            'valor_atual' => $p['valor_atual'],
            'valorizacao_pct' => $p['valorizacao_pct'],
            'variacao_dia_reais' => $p['variacao_dia_reais'],
            'preco' => $m['preco'] ?? null,
            'variacao_dia_pct' => $m['variacao_dia_pct'] ?? null,
            'abertura' => $m['abertura'] ?? null,
            'minima_dia' => $m['minima_dia'] ?? null,
            'maxima_dia' => $m['maxima_dia'] ?? null,
            'minima_52s' => $m['minima_52s'] ?? null,
            'maxima_52s' => $m['maxima_52s'] ?? null,
            'volume' => $m['volume'] ?? null,
            'volume_medio' => $m['volume_medio'] ?? null,
            'dividend_yield' => $m['dividend_yield'] ?? null,
            'preco_lucro' => $m['preco_lucro'] ?? null,
            'ultimo_dividendo' => $m['ultimo_dividendo'] ?? null,
            'ultimo_dividendo_data' => $m['ultimo_dividendo_data'] ?? null,
            'atualizado' => $atualizado,
            'capturado_em' => $m['capturado_em'] ?? null,
            // interno (base da variação do dia da posição), removido antes de sair
            '_base' => $p['variacao_dia_base'],
        ];
    }

    // Maiores altas no topo e maiores quedas no fim (variação do dia em %); sem variação
    // depois; ativos sem cotação nesta coleta depois de todos, pelo valor da posição
    private function ordem(array $a): array
    {
        return [
            !$a['atualizado'],
            $a['variacao_dia_pct'] === null,
            -($a['variacao_dia_pct'] ?? 0),
            -($a['valor_atual'] ?? 0),
            $a['ticker'],
        ];
    }

    // Variação do dia só dos ativos cotados nesta coleta: a dos demais é de outro pregão
    private function totais(Collection $posicoes, Collection $ativos): array
    {
        $atualizados = $ativos->where('atualizado', true);
        $comVariacao = $atualizados->whereNotNull('variacao_dia_reais');

        $patrimonio = round((float) $posicoes->sum(fn ($p) => $p['valor_atual'] ?? $p['total_investido']), 2);
        $investido = round((float) $posicoes->sum('total_investido'), 2);
        $valorizacao = round($patrimonio - $investido, 2);
        $variacaoDia = round((float) $comVariacao->sum('variacao_dia_reais'), 2);
        $base = (float) $comVariacao->sum('_base');

        return [
            'patrimonio' => $patrimonio,
            'variacao_dia' => $comVariacao->isEmpty() ? null : $variacaoDia,
            'variacao_dia_pct' => $base > 0 ? $variacaoDia / $base * 100 : null,
            'investido' => $investido,
            'valorizacao' => $valorizacao,
            'valorizacao_pct' => $investido > 0 ? $valorizacao / $investido * 100 : null,
            'altas' => $atualizados->filter(fn ($a) => round((float) $a['variacao_dia_pct'], 2) > 0)->count(),
            'quedas' => $atualizados->filter(fn ($a) => round((float) $a['variacao_dia_pct'], 2) < 0)->count(),
            'atualizados' => $atualizados->count(),
            'total' => $ativos->count(),
        ];
    }

    private function destaques(Collection $ativos): array
    {
        $comVariacao = $ativos->where('atualizado', true)->whereNotNull('variacao_dia_pct');
        $resumo = fn ($a) => $a ? ['ticker' => $a['ticker'], 'variacao_dia_pct' => $a['variacao_dia_pct']] : null;

        $alta = $comVariacao->sortByDesc('variacao_dia_pct')->first();
        $queda = $comVariacao->sortBy('variacao_dia_pct')->first();

        return [
            'alta' => $alta && round($alta['variacao_dia_pct'], 2) > 0 ? $resumo($alta) : null,
            'queda' => $queda && round($queda['variacao_dia_pct'], 2) < 0 ? $resumo($queda) : null,
        ];
    }
}
