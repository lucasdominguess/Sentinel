<?php

namespace App\Repositories;

use App\Contracts\Repositories\CotacaoRepositoryInterface;
use App\Models\Acao;
use App\Models\Cotacao;
use Illuminate\Support\Collection;

// Leitura de `cotacoes` (só o coletor Python grava). Os horários recebidos vêm do próprio
// banco (coletas.inicio/fim), então a comparação com capturado_em não depende de fuso.
// Consultas sem SQL exclusivo do Postgres, para rodar também no SQLite dos testes.
class CotacaoRepository implements CotacaoRepositoryInterface
{
    public function __construct(
        private Cotacao $cotacaoModel,
        private Acao $acaoModel,
    ) {}

    // Linha de cada ativo gravada dentro da janela da coleta (a mais recente, se houver
    // mais de uma), indexada por acao_id
    public function daColeta(array $acaoIds, string $inicio, string $fim): Collection
    {
        if (!$acaoIds) {
            return collect();
        }

        return $this->cotacaoModel->query()
            ->whereIn('acao_id', $acaoIds)
            ->whereBetween('capturado_em', [$inicio, $fim])
            ->orderByDesc('capturado_em')
            ->orderByDesc('id')
            ->get()
            ->unique('acao_id')
            ->keyBy('acao_id');
    }

    // Última linha conhecida de cada ativo (até $ate, inclusive), indexada por acao_id
    public function ultimasConhecidas(array $acaoIds, ?string $ate = null): Collection
    {
        if (!$acaoIds) {
            return collect();
        }

        $ultimas = $this->cotacaoModel->query()
            ->selectRaw('acao_id, max(capturado_em) as ultima')
            ->whereIn('acao_id', $acaoIds)
            ->when($ate, fn ($q) => $q->where('capturado_em', '<=', $ate))
            ->groupBy('acao_id');

        return $this->cotacaoModel->query()
            ->select('cotacoes.*')
            ->joinSub($ultimas, 'u', fn ($j) => $j
                ->on('cotacoes.acao_id', '=', 'u.acao_id')
                ->on('cotacoes.capturado_em', '=', 'u.ultima'))
            ->orderByDesc('cotacoes.id')
            ->get()
            ->unique('acao_id')
            ->keyBy('acao_id');
    }

    // Algum ativo teve cotação com o pregão aberto na data (feriado e antes da abertura: não)
    public function houvePregao(array $acaoIds, string $data): bool
    {
        if (!$acaoIds) {
            return false;
        }

        return $this->cotacaoModel->query()
            ->whereIn('acao_id', $acaoIds)
            ->where('estado_mercado', 'REGULAR')
            ->whereBetween('capturado_em', ["{$data} 00:00:00", "{$data} 23:59:59"])
            ->exists();
    }

    // Quantos ativos o coletor busca (acoes.ativo = true): uma coleta que cobriu menos
    // que isso foi uma execução manual com poucos tickers
    public function ativosMonitorados(): int
    {
        return $this->acaoModel->query()->where('ativo', true)->count();
    }
}
