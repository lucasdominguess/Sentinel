{{--
  Banner da análise da carteira (PNG do Telegram, via rsvg-convert). Recebe de BannerAnalise::svg():
    $a          AnaliseCarteiraService::analise()
    $f          BannerAnalise (formatação: brl, rs, pct, tom)
    $linhas     ativos exibidos (até BannerAnalise::MAX_LINHAS); $ocultos quantos ficaram de fora
    $titulo, $subtitulo, $geradoEm

  Exceção à regra "só token": o PNG é renderizado fora do navegador e não lê CSS vars,
  então as cores abaixo são os valores do tema escuro de tokens.css, copiados à mão.
--}}
@php
    $c = [
        'bg' => '#0a0a0b', 'surface' => '#121214', 'surface2' => '#1a1a1e', 'border' => '#24242a',
        'divider' => '#1f1f24', 'text' => '#f4f4f5', 'text2' => '#a1a1aa', 'text3' => '#8b8b95',
        'accent' => '#a78bfa', 'up' => '#4ade80', 'down' => '#f87171', 'flat' => '#a1a1aa',
    ];
    $W = \App\Services\Telegram\BannerAnalise::LARGURA;
    $P = 56;
    $t = $a['totais'];
    $tomGanho = $f->tom($t['ganho']);

    $yLista = 612;
    $hLinha = 78;
    $yRodape = $yLista + 56 + max(count($linhas), 1) * $hLinha + ($ocultos ? 44 : 0) + 24;
    $H = $yRodape + 72;

    $cardW = ($W - 2 * $P - 2 * 16) / 3;
    $kpis = [
        ['rotulo' => 'VS. PREÇO MÉDIO', 'valor' => $f->rs($t['valorizacao']), 'tom' => $f->tom($t['valorizacao']),
         'sub' => $t['valorizacao_pct'] !== null ? $f->pct($t['valorizacao_pct']) : '—', 'subTom' => $f->tom($t['valorizacao_pct'])],
        ['rotulo' => 'TOTAL INVESTIDO', 'valor' => 'R$ ' . $f->brl($t['investido']), 'tom' => 'text',
         'sub' => 'custo da posição aberta', 'subTom' => 'text3'],
        ['rotulo' => 'COMPRAS − VENDAS', 'valor' => abs($t['fluxo']) > 0.004 ? $f->rs($t['fluxo']) : 'R$ 0,00', 'tom' => 'text',
         'sub' => abs($t['realizado']) > 0.004 ? 'lucro realizado ' . $f->rs($t['realizado']) : 'sem vendas no período', 'subTom' => 'text3'],
    ];
    $fonte = "Inter, 'DejaVu Sans', 'Segoe UI', Arial, sans-serif";
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="{{ $W }}" height="{{ $H }}" viewBox="0 0 {{ $W }} {{ $H }}" font-family="{{ $fonte }}">
  <rect width="{{ $W }}" height="{{ $H }}" fill="{{ $c['bg'] }}"/>
  <rect width="{{ $W }}" height="6" fill="{{ $c['accent'] }}"/>

  {{-- Cabeçalho --}}
  <text x="{{ $P }}" y="82" font-size="20" font-weight="700" letter-spacing="3" fill="{{ $c['accent'] }}">SENTINEL · ANÁLISE {{ \Illuminate\Support\Str::upper($a['rotulo']) }}</text>
  <text x="{{ $P }}" y="138" font-size="42" font-weight="700" fill="{{ $c['text'] }}">{{ $titulo }}</text>
  <text x="{{ $P }}" y="176" font-size="21" fill="{{ $c['text3'] }}">{{ $subtitulo }}</text>

  {{-- Resultado do período --}}
  <rect x="{{ $P }}" y="208" width="{{ $W - 2 * $P }}" height="220" rx="24" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
  <text x="{{ $P + 36 }}" y="258" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">RESULTADO NO PERÍODO</text>
  <text x="{{ $P + 36 }}" y="334" font-size="62" font-weight="700" fill="{{ $c[$tomGanho] }}">{{ $f->rs($t['ganho']) }}</text>
  @if ($t['rentabilidade'] !== null)
    @php $tomR = $f->tom($t['rentabilidade']); @endphp
    <rect x="{{ $P + 36 }}" y="358" width="190" height="44" rx="22" fill="{{ $c[$tomR] }}" fill-opacity="0.14"/>
    <text x="{{ $P + 36 + 95 }}" y="388" font-size="23" font-weight="700" text-anchor="middle" fill="{{ $c[$tomR] }}">{{ $f->pct($t['rentabilidade']) }}</text>
  @endif

  <line x1="{{ $W - $P - 330 }}" y1="244" x2="{{ $W - $P - 330 }}" y2="392" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $W - $P - 36 }}" y="258" font-size="17" font-weight="600" letter-spacing="2" text-anchor="end" fill="{{ $c['text3'] }}">PATRIMÔNIO</text>
  <text x="{{ $W - $P - 36 }}" y="306" font-size="36" font-weight="700" text-anchor="end" fill="{{ $c['text'] }}">R$ {{ $f->brl($t['patrimonio']) }}</text>
  @if ($a['base'])
    <text x="{{ $W - $P - 36 }}" y="346" font-size="18" text-anchor="end" fill="{{ $c['text3'] }}">era R$ {{ $f->brl($t['valor_inicial']) }}</text>
    <text x="{{ $W - $P - 36 }}" y="374" font-size="18" text-anchor="end" fill="{{ $c['text3'] }}">em {{ \Illuminate\Support\Carbon::parse($a['base'])->format('d/m/Y') }}</text>
  @endif

  {{-- KPIs --}}
  @foreach ($kpis as $i => $k)
    @php $x = $P + $i * ($cardW + 16); @endphp
    <rect x="{{ $x }}" y="452" width="{{ $cardW }}" height="128" rx="20" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
    <text x="{{ $x + 24 }}" y="490" font-size="15" font-weight="600" letter-spacing="1.5" fill="{{ $c['text3'] }}">{{ $k['rotulo'] }}</text>
    <text x="{{ $x + 24 }}" y="530" font-size="28" font-weight="700" fill="{{ $c[$k['tom']] }}">{{ $k['valor'] }}</text>
    <text x="{{ $x + 24 }}" y="561" font-size="17" font-weight="{{ $k['subTom'] === 'text3' ? 400 : 700 }}" fill="{{ $c[$k['subTom']] }}">{{ $k['sub'] }}</text>
  @endforeach

  {{-- Ativos --}}
  <text x="{{ $P }}" y="{{ $yLista + 28 }}" font-size="15" font-weight="600" letter-spacing="1.5" fill="{{ $c['text3'] }}">ATIVO</text>
  <text x="{{ $W - $P - 300 }}" y="{{ $yLista + 28 }}" font-size="15" font-weight="600" letter-spacing="1.5" text-anchor="end" fill="{{ $c['text3'] }}">NO PERÍODO</text>
  <text x="{{ $W - $P }}" y="{{ $yLista + 28 }}" font-size="15" font-weight="600" letter-spacing="1.5" text-anchor="end" fill="{{ $c['text3'] }}">VS. PREÇO MÉDIO</text>
  <line x1="{{ $P }}" y1="{{ $yLista + 44 }}" x2="{{ $W - $P }}" y2="{{ $yLista + 44 }}" stroke="{{ $c['border'] }}" stroke-width="2"/>

  @forelse ($linhas as $i => $l)
    @php
      $y = $yLista + 56 + $i * $hLinha;
      $tg = $l['ganho_pct'] !== null ? $f->tom($l['ganho_pct']) : $f->tom($l['ganho']);
      $tv = $f->tom($l['valorizacao_pct']);
    @endphp
    @if ($i % 2 === 1)
      <rect x="{{ $P - 16 }}" y="{{ $y }}" width="{{ $W - 2 * $P + 32 }}" height="{{ $hLinha }}" rx="12" fill="{{ $c['surface'] }}"/>
    @endif
    <text x="{{ $P }}" y="{{ $y + 34 }}" font-size="25" font-weight="700" fill="{{ $c['text'] }}">{{ $f->ticker($l['ticker']) }}</text>
    <text x="{{ $P }}" y="{{ $y + 60 }}" font-size="17" fill="{{ $c['text3'] }}">{{ \Illuminate\Support\Str::limit($l['nome'] ?? '', 30) }}{{ $l['quantidade'] > 0 ? ' · ' . $l['quantidade'] . ' cotas' : ' · vendido' }}</text>

    <text x="{{ $W - $P - 300 }}" y="{{ $y + 34 }}" font-size="25" font-weight="700" text-anchor="end" fill="{{ $c[$tg] }}">{{ $l['ganho_pct'] !== null ? $f->pct($l['ganho_pct']) : '—' }}</text>
    <text x="{{ $W - $P - 300 }}" y="{{ $y + 60 }}" font-size="18" text-anchor="end" fill="{{ $c['text2'] }}">{{ $f->rs($l['ganho']) }}</text>

    @if ($l['valorizacao_pct'] !== null)
      <text x="{{ $W - $P }}" y="{{ $y + 34 }}" font-size="23" font-weight="700" text-anchor="end" fill="{{ $c[$tv] }}">{{ $f->pct($l['valorizacao_pct']) }}</text>
      <text x="{{ $W - $P }}" y="{{ $y + 60 }}" font-size="17" text-anchor="end" fill="{{ $c['text3'] }}">PM R$ {{ $f->brl($l['preco_medio']) }} → R$ {{ $f->brl($l['preco']) }}</text>
    @else
      <text x="{{ $W - $P }}" y="{{ $y + 34 }}" font-size="23" text-anchor="end" fill="{{ $c['text3'] }}">—</text>
    @endif
  @empty
    <text x="{{ $P }}" y="{{ $yLista + 100 }}" font-size="21" fill="{{ $c['text3'] }}">Nenhum ativo na carteira no período.</text>
  @endforelse

  @if ($ocultos)
    <text x="{{ $P }}" y="{{ $yLista + 56 + count($linhas) * $hLinha + 32 }}" font-size="18" fill="{{ $c['text3'] }}">+ {{ $ocultos }} {{ $ocultos === 1 ? 'ativo' : 'ativos' }} no painel</text>
  @endif

  {{-- Rodapé --}}
  <line x1="{{ $P }}" y1="{{ $yRodape }}" x2="{{ $W - $P }}" y2="{{ $yRodape }}" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $P }}" y="{{ $yRodape + 40 }}" font-size="16" fill="{{ $c['text3'] }}">Gerado em {{ $geradoEm }}</text>
  <text x="{{ $W - $P }}" y="{{ $yRodape + 40 }}" font-size="16" text-anchor="end" fill="{{ $c['text3'] }}">resultado = valor final − inicial − (compras − vendas)</text>
</svg>
