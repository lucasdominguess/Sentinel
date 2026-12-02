<?php

namespace App\DTOs;

use App\Models\Cotacao;
use App\Services\AnaliseCarteiraService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

// Campos de mercado de uma linha de `cotacoes` para o banner das cotações da carteira.
// A posição (cotas, PM, valorização) vem de MovimentacaoService::posicoes e é combinada
// no CotacoesCarteiraService. Números saem como float (o banner formata).
class CotacaoCarteiraResponseDTO implements \JsonSerializable
{
    // Fuso em que o Postgres grava os timestamp sem fuso (now() do servidor). No dev,
    // SHOW timezone = America/Sao_Paulo; se o de produção for UTC, troque aqui — é o único
    // ponto de conversão do horário exibido (coleta e capturado_em).
    public const FUSO_BANCO = 'America/Sao_Paulo';

    public function __construct(
        public readonly int $acaoId,
        public readonly ?float $preco,
        public readonly ?float $fechamentoAnterior,
        public readonly ?float $abertura,
        public readonly ?float $minimaDia,
        public readonly ?float $maximaDia,
        public readonly ?float $variacaoDiaPct,
        public readonly ?float $minima52s,
        public readonly ?float $maxima52s,
        public readonly ?int $volume,
        public readonly ?int $volumeMedio,
        public readonly ?float $dividendYield,
        public readonly ?float $precoLucro,
        public readonly ?float $ultimoDividendo,
        public readonly ?string $ultimoDividendoData,
        public readonly ?string $estadoMercado,
        public readonly ?string $capturadoEm,
    ) {}

    public static function fromModel(Cotacao $model): self
    {
        $f = fn ($v) => $v !== null ? (float) $v : null;
        $preco = $f($model->preco);
        $anterior = $f($model->fechamento_anterior);

        // Linha antiga sem a % gravada: deriva do preço e do fechamento anterior
        $variacaoPct = $f($model->variacao_dia_pct)
            ?? ($preco !== null && $anterior ? ($preco / $anterior - 1) * 100 : null);

        return new self(
            acaoId: (int) $model->acao_id,
            preco: $preco,
            fechamentoAnterior: $anterior,
            abertura: $f($model->abertura),
            minimaDia: $f($model->minima_dia),
            maximaDia: $f($model->maxima_dia),
            variacaoDiaPct: $variacaoPct,
            minima52s: $f($model->minima_52s),
            maxima52s: $f($model->maxima_52s),
            volume: $model->volume,
            volumeMedio: $model->volume_medio,
            dividendYield: $f($model->dividend_yield),
            precoLucro: $f($model->preco_lucro),
            ultimoDividendo: $f($model->ultimo_dividendo),
            ultimoDividendoData: $model->ultimo_dividendo_data?->format('Y-m-d'),
            estadoMercado: $model->estado_mercado,
            capturadoEm: self::horaB3($model->capturado_em)?->format('Y-m-d H:i:s'),
        );
    }

    // Timestamp lido do banco (o cast o rotula com o fuso do app, mas o relógio é o do
    // Postgres) convertido para o horário da B3
    public static function horaB3(?CarbonInterface $momento): ?Carbon
    {
        if ($momento === null) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $momento->format('Y-m-d H:i:s'), self::FUSO_BANCO)
            ->setTimezone(AnaliseCarteiraService::FUSO);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function toArray(): array
    {
        return [
            'acao_id' => $this->acaoId,
            'preco' => $this->preco,
            'fechamento_anterior' => $this->fechamentoAnterior,
            'abertura' => $this->abertura,
            'minima_dia' => $this->minimaDia,
            'maxima_dia' => $this->maximaDia,
            'variacao_dia_pct' => $this->variacaoDiaPct,
            'minima_52s' => $this->minima52s,
            'maxima_52s' => $this->maxima52s,
            'volume' => $this->volume,
            'volume_medio' => $this->volumeMedio,
            'dividend_yield' => $this->dividendYield,
            'preco_lucro' => $this->precoLucro,
            'ultimo_dividendo' => $this->ultimoDividendo,
            'ultimo_dividendo_data' => $this->ultimoDividendoData,
            'estado_mercado' => $this->estadoMercado,
            'capturado_em' => $this->capturadoEm,
        ];
    }
}
