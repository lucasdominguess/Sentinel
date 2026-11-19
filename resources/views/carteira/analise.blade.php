{{--
  Análise da carteira por período — a mesma que vai como banner no Telegram.
  Recebe do PainelController@analise:
    $analise     AnaliseCarteiraService::analise(): ['periodo','rotulo','data','vazio','de','ate','fim',
                 'pregao','base','pregoes','totais','ativos','destaques']
    $periodos    [chave => rótulo] (dia, semana, mes)
    $escolhida   ?string data pedida no calendário (null = hoje)
    $titulo, $subtitulo  textos do período (os mesmos do banner; subtítulo nulo sem pregão)
    $calendario  ['min','max','pregoes'] para o <x-date-picker>
--}}
@extends('layouts.monitor')

@section('title', 'Análise ' . \Illuminate\Support\Str::lower($analise['rotulo']) . ' · Sentinel')

@push('styles')
    @vite('resources/css/pages/analise.css')
@endpush

@section('content')
    @php
        $brl = fn ($v) => number_format(abs((float) $v), 2, ',', '.');
        $dataBr = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
        $tom = fn ($v) => round((float) $v, 2) > 0 ? 'up' : (round((float) $v, 2) < 0 ? 'down' : 'flat');
        $rs = fn ($v) => ['up' => '+', 'down' => '−', 'flat' => ''][$tom($v)] . 'R$ ' . $brl($v);

        $a = $analise;
        $t = $a['totais'];
        $link = fn ($periodo) => route('painel.carteira.analise', array_filter(['periodo' => $periodo, 'data' => $escolhida]));
        $nomes = ['dia' => 'do dia', 'semana' => 'da semana', 'mes' => 'do mês'];
    @endphp

    <section class="page-header">
        <div class="page-header__title">
            <span class="kicker">Carteira · Análise</span>
            <h1 class="h1">Análise {{ \Illuminate\Support\Str::lower($a['rotulo']) }}</h1>
            <p class="page-header__lead">Quanto a carteira ganhou ou perdeu no período e como cada ativo está em relação ao preço médio. É o mesmo resumo enviado no Telegram.</p>
        </div>
        <div class="page-header__actions">
            <a class="btn btn-ghost" href="{{ route('painel.carteira') }}">Meus ativos</a>
            <a class="btn btn-ghost" href="{{ route('painel.carteira.evolucao') }}">Evolução</a>
        </div>
    </section>

    @if (!$calendario['min'])
        <div class="empty" style="margin-top:28px">
            <div class="empty__icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg>
            </div>
            <h2>Nenhuma movimentação registrada</h2>
            <p>A análise começa na sua primeira compra. Registre uma movimentação para acompanhar o resultado da carteira.</p>
            <a class="btn btn-primary" href="{{ route('painel.movimentacoes.create') }}">Registrar movimentação</a>
        </div>
    @else
        <div class="toolbar">
            <nav class="seg" aria-label="Período da análise">
                @foreach ($periodos as $k => $rotulo)
                    <a href="{{ $link($k) }}" @if($a['periodo'] === $k) aria-current="true" @endif>{{ $rotulo }}</a>
                @endforeach
            </nav>
            <div class="ana-ref">
                <span class="label">Referência</span>
                <x-date-picker class="datepicker--end" :action="route('painel.carteira.analise')" :value="$a['data']"
                               :min="$calendario['min']" :max="$calendario['max']" :pregoes="$calendario['pregoes']" label="Data de referência">
                    <input type="hidden" name="periodo" value="{{ $a['periodo'] }}">
                </x-date-picker>
            </div>
        </div>

        <p class="results-meta">
            {{ $titulo }}@if ($subtitulo) · {{ $subtitulo }}@endif
        </p>

        @if ($a['vazio'])
            <div class="empty">
                <div class="empty__icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="3" width="12" height="11" rx="2"/><path d="M2 6.5h12M5.5 1.5v3M10.5 1.5v3" stroke-linecap="round"/></svg>
                </div>
                <h2>Sem pregões no período</h2>
                <p>Não há fechamentos registrados entre {{ $dataBr($a['de']) }} e {{ $dataBr($a['ate']) }}. Escolha outra data.</p>
            </div>
        @else
            <dl class="ana-kpis">
                <div class="card ana-kpi ana-kpi--hero">
                    <dt>Resultado {{ $nomes[$a['periodo']] }}</dt>
                    <dd class="ana-kpi__val tone-{{ $tom($t['ganho']) }}">{{ $rs($t['ganho']) }}</dd>
                    <dd class="ana-kpi__sub">
                        @if ($t['rentabilidade'] !== null)
                            <x-badge-var :pct="$t['rentabilidade']" /> rentabilidade no período
                        @else
                            sem pregão anterior para comparar
                        @endif
                    </dd>
                </div>
                <div class="card ana-kpi">
                    <dt>Patrimônio</dt>
                    <dd class="ana-kpi__val"><span class="price__cur">R$</span>{{ $brl($t['patrimonio']) }}</dd>
                    <dd class="ana-kpi__sub">{{ $a['base'] ? 'era R$ ' . $brl($t['valor_inicial']) . ' em ' . $dataBr($a['base']) : 'carteira iniciada no período' }}</dd>
                </div>
                <div class="card ana-kpi">
                    <dt>Vs. preço médio</dt>
                    <dd class="ana-kpi__val tone-{{ $tom($t['valorizacao']) }}">{{ $rs($t['valorizacao']) }}</dd>
                    <dd class="ana-kpi__sub">
                        @if ($t['valorizacao_pct'] !== null) <x-badge-var :pct="$t['valorizacao_pct']" /> @endif
                        sobre R$ {{ $brl($t['investido']) }} investidos
                    </dd>
                </div>
                <div class="card ana-kpi">
                    <dt>Compras − vendas</dt>
                    <dd class="ana-kpi__val">{{ abs($t['fluxo']) > 0.004 ? $rs($t['fluxo']) : 'R$ 0,00' }}</dd>
                    <dd class="ana-kpi__sub">
                        @if (abs($t['realizado']) > 0.004)
                            lucro realizado <span class="tone-{{ $tom($t['realizado']) }}">{{ $rs($t['realizado']) }}</span>
                        @else
                            sem vendas no período
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="ana-destaques">
                @foreach (['altas' => 'Maiores altas', 'quedas' => 'Maiores quedas'] as $k => $titulo)
                    <section class="card ana-card" aria-labelledby="ana-{{ $k }}">
                        <h2 class="ana-card__title" id="ana-{{ $k }}">{{ $titulo }}</h2>
                        @if ($a['destaques'][$k])
                            <ol class="ana-top">
                                @foreach ($a['destaques'][$k] as $d)
                                    <li>
                                        <a class="ticker" href="{{ route('painel.show', $d['acao_id']) }}"><x-ticker :value="$d['ticker']" /></a>
                                        <span class="ana-top__rs tone-{{ $tom($d['ganho']) }}">{{ $rs($d['ganho']) }}</span>
                                        <x-badge-var :pct="$d['ganho_pct']" />
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <p class="ana-card__note">{{ $k === 'altas' ? 'Nenhum ativo subiu' : 'Nenhum ativo caiu' }} no período.</p>
                        @endif
                    </section>
                @endforeach
            </div>

            <section class="card ana-card" aria-labelledby="ana-ativos">
                <div class="ana-card__head">
                    <h2 class="ana-card__title" id="ana-ativos">Por ativo</h2>
                    <a class="btn btn-ghost btn--sm" href="{{ route('painel.carteira.analise.banner', ['periodo' => $a['periodo'], 'data' => $a['data']]) }}" target="_blank" rel="noopener">Ver banner do Telegram</a>
                </div>
                <div class="ana-lista" role="table" aria-label="Resultado por ativo">
                    <div class="ana-lista__row ana-lista__row--head" role="row">
                        <span role="columnheader">Ativo</span>
                        <span role="columnheader" class="r">Preço médio</span>
                        <span role="columnheader" class="r">Fechamento</span>
                        <span role="columnheader" class="r">No período</span>
                        <span role="columnheader" class="r">Vs. preço médio</span>
                    </div>
                    @foreach ($a['ativos'] as $l)
                        <div class="ana-lista__row" role="row">
                            <div role="cell" class="ana-lista__id">
                                <a class="ticker" href="{{ route('painel.show', $l['acao_id']) }}"><x-ticker :value="$l['ticker']" /></a>
                                <span class="ana-lista__name" title="{{ $l['nome'] }}">{{ $l['quantidade'] > 0 ? $l['quantidade'] . ' cotas · ' : 'vendido · ' }}{{ $l['nome'] }}</span>
                            </div>
                            <span role="cell" class="r muted">{{ $l['preco_medio'] !== null ? 'R$ ' . $brl($l['preco_medio']) : '—' }}</span>
                            <span role="cell" class="r muted">{{ $l['preco'] !== null ? 'R$ ' . $brl($l['preco']) : '—' }}</span>
                            <div role="cell" class="r ana-lista__val">
                                @if ($l['ganho_pct'] !== null) <x-badge-var :pct="$l['ganho_pct']" /> @endif
                                <span class="tone-{{ $tom($l['ganho']) }}">{{ $rs($l['ganho']) }}</span>
                            </div>
                            <div role="cell" class="r ana-lista__val">
                                @if ($l['valorizacao_pct'] !== null)
                                    <x-badge-var :pct="$l['valorizacao_pct']" />
                                    <span class="tone-{{ $tom($l['valorizacao']) }}">{{ $rs($l['valorizacao']) }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="ana-card__note">No período = valor final − valor inicial − (compras − vendas), por ativo. Vs. preço médio = fechamento contra o custo médio das cotas em carteira.</p>
            </section>
        @endif
    @endif
@endsection

@push('scripts')
    @vite('resources/js/components/date-picker.js')
@endpush
