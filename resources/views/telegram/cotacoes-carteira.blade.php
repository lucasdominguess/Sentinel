{{--
  Banner das cotações da carteira na última coleta (PNG do Telegram, via rsvg-convert).
  Recebe só as chaves do contrato de CotacoesCarteiraService::relatorio():
    $coleta   { id, inicio, fim, ativos_ok, ativos_falha, com_falha }
    $data     'Y-m-d'
    $hora     'H:i' (horário de exibição)
    $totais   { patrimonio, variacao_dia, variacao_dia_pct, investido, valorizacao, valorizacao_pct, altas, quedas, atualizados, total }
    $ativos   lista na ordem recebida; o Service ordena e corta nas linhas, a view só percorre
    $ocultos  quantos ativos ficaram fora das linhas (rodapé "+N ativos no painel")
  Exceção à regra "só token": o PNG é renderizado fora do navegador e não lê CSS vars,
  então as cores abaixo são os valores do tema escuro de tokens.css, copiados à mão
  (mesma exceção de banner.blade.php). Os formatadores replicam os de BannerAnalise.
--}}
@php
    $c = [
        'bg' => '#0a0a0b', 'surface' => '#121214', 'border' => '#24242a', 'divider' => '#1f1f24',
        'text' => '#f4f4f5', 'text2' => '#a1a1aa', 'text3' => '#8b8b95',
        'accent' => '#a78bfa', 'up' => '#4ade80', 'down' => '#f87171', 'flat' => '#a1a1aa',
    ];
    $W = 1080;
    $P = 56;
    $n = count($ativos);
    $hLinha = 104;
    $yLista = 532;
    $yRodape = $yLista + max($n, 1) * $hLinha + ($ocultos ? 56 : 0) + 24;
    $H = $yRodape + 72;
    $fonte = "Inter, 'DejaVu Sans', 'Segoe UI', Arial, sans-serif";
    $xFaixa = 590;
    $wFaixa = 180;

    // Formatação: mesma saída de BannerAnalise (tom, rs, pct, brl, ticker), com seta em todas as variações
    $tom = fn (?float $v) => $v === null ? 'flat' : (round($v, 2) > 0 ? 'up' : (round($v, 2) < 0 ? 'down' : 'flat'));
    $seta = ['up' => '▲ ', 'down' => '▼ ', 'flat' => ''];
    $sinal = ['up' => '+', 'down' => '−', 'flat' => ''];
    $brl = fn (?float $v) => $v === null ? '—' : number_format(abs($v), 2, ',', '.');
    $preco = fn (?float $v) => $v === null ? '—' : 'R$ ' . $brl($v);
    $varRs = fn (?float $v) => $v === null ? '—' : $seta[$tom($v)] . $sinal[$tom($v)] . 'R$ ' . $brl($v);
    $varPct = fn (?float $v) => $v === null ? '—' : $seta[$tom($v)] . number_format(abs($v), 2, ',', '.') . '%';
    $num = fn (?float $v, int $casas = 1) => $v === null ? '—' : number_format($v, $casas, ',', '.');
    $qtd = fn (?float $v) => $v === null ? '—' : number_format($v, floor($v) == $v ? 0 : 2, ',', '.');
    $ticker = fn (string $t) => str_contains($t, '.') ? \Illuminate\Support\Str::beforeLast($t, '.') : $t;
    $hm = fn (?string $ts) => $ts ? \Illuminate\Support\Carbon::parse($ts)->format('H:i') : '—';

    $tituloColeta = 'Coleta das ' . str_replace(':', 'h', $hora);
    $subtitulo = \Illuminate\Support\Carbon::parse($data)->locale('pt_BR')->isoFormat('dddd, D [de] MMMM');
    $t = $totais;
    $tomDia = $tom($t['variacao_dia']);
    $tomVal = $tom($t['valorizacao']);
    $xDireita = 560;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="{{ $W }}" height="{{ $H }}" viewBox="0 0 {{ $W }} {{ $H }}" font-family="{{ $fonte }}" style="font-variant-numeric: tabular-nums">
  <rect width="{{ $W }}" height="{{ $H }}" fill="{{ $c['bg'] }}"/>
  <rect width="{{ $W }}" height="6" fill="{{ $c['accent'] }}"/>

  {{-- Cabeçalho --}}
  <text x="{{ $P }}" y="82" font-size="20" font-weight="700" letter-spacing="3" fill="{{ $c['accent'] }}">SENTINEL · CARTEIRA AO VIVO</text>
  <text x="{{ $P }}" y="138" font-size="42" font-weight="700" fill="{{ $c['text'] }}">{{ $tituloColeta }}</text>
  <text x="{{ $P }}" y="176" font-size="21" fill="{{ $c['text3'] }}">{{ $subtitulo }}</text>
  <text x="{{ $W - $P }}" y="138" font-size="22" font-weight="600" text-anchor="end" fill="{{ $c['text2'] }}">{{ $t['atualizados'] }} de {{ $t['total'] }} ativos atualizados</text>

  {{-- Resumo da carteira --}}
  <rect x="{{ $P }}" y="208" width="{{ $W - 2 * $P }}" height="270" rx="24" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
  <text x="{{ $P + 36 }}" y="258" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">PATRIMÔNIO</text>
  <text x="{{ $P + 36 }}" y="326" font-size="46" font-weight="700" fill="{{ $c['text'] }}">{{ $preco($t['patrimonio']) }}</text>
  <text x="{{ $P + 36 }}" y="366" font-size="18" fill="{{ $c['text3'] }}">a preço da coleta · investido {{ $preco($t['investido']) }}</text>
  <text x="{{ $P + 36 }}" y="440" font-size="18" fill="{{ $c['text2'] }}">{{ $t['altas'] }} em alta · {{ $t['quedas'] }} em queda</text>

  <line x1="{{ $xDireita - 30 }}" y1="240" x2="{{ $xDireita - 30 }}" y2="452" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $xDireita }}" y="258" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">VARIAÇÃO DO DIA</text>
  <text x="{{ $xDireita }}" y="306" font-size="32" font-weight="700" fill="{{ $c[$tomDia] }}">{{ $varRs($t['variacao_dia']) }}</text>
  <text x="{{ $xDireita }}" y="342" font-size="24" font-weight="700" fill="{{ $c[$tomDia] }}">{{ $varPct($t['variacao_dia_pct']) }}</text>
  <text x="{{ $xDireita }}" y="378" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">VS. PREÇO MÉDIO</text>
  <text x="{{ $xDireita }}" y="426" font-size="32" font-weight="700" fill="{{ $c[$tomVal] }}">{{ $varRs($t['valorizacao']) }}</text>
  <text x="{{ $xDireita }}" y="462" font-size="24" font-weight="700" fill="{{ $c[$tomVal] }}">{{ $varPct($t['valorizacao_pct']) }}</text>

  {{-- Cabeçalho das colunas --}}
  <text x="{{ $P }}" y="510" font-size="15" font-weight="600" letter-spacing="1.5" fill="{{ $c['text3'] }}">ATIVO</text>
  <text x="{{ $W - $P - 420 }}" y="510" font-size="15" font-weight="600" letter-spacing="1.5" text-anchor="end" fill="{{ $c['text3'] }}">PREÇO</text>
  <text x="{{ $W - $P - 230 }}" y="510" font-size="15" font-weight="600" letter-spacing="1.5" text-anchor="end" fill="{{ $c['text3'] }}">VAR. DIA</text>
  <text x="{{ $W - $P }}" y="510" font-size="15" font-weight="600" letter-spacing="1.5" text-anchor="end" fill="{{ $c['text3'] }}">POSIÇÃO NO DIA</text>
  <line x1="{{ $P }}" y1="520" x2="{{ $W - $P }}" y2="520" stroke="{{ $c['border'] }}" stroke-width="2"/>

  @if ($n === 0)
    <text x="{{ $P }}" y="{{ $yLista + 60 }}" font-size="21" fill="{{ $c['text3'] }}">Nenhum ativo da carteira nesta coleta.</text>
  @endif

  {{-- Uma linha por ativo, em 2 níveis: mercado (nível 1 e 2) e posição (nível 3) --}}
  @foreach ($ativos as $i => $a)
    @php
      $y0 = $yLista + $i * $hLinha;
      $ok = (bool) $a['atualizado'];
      $tomD = $tom($a['variacao_dia_pct']);
      $tomR = $tom($a['variacao_dia_reais']);
      $tomV = $tom($a['valorizacao_pct']);
      $temFaixa = $ok && $a['preco'] !== null && $a['minima_dia'] !== null && $a['maxima_dia'] !== null
          && $a['maxima_dia'] > $a['minima_dia'];
      $xMarca = $temFaixa
          ? max($xFaixa, min($xFaixa + $wFaixa, $xFaixa + ($a['preco'] - $a['minima_dia']) / ($a['maxima_dia'] - $a['minima_dia']) * $wFaixa))
          : 0;
      $pos52 = ($a['preco'] !== null && $a['minima_52s'] !== null && $a['maxima_52s'] !== null && $a['maxima_52s'] > $a['minima_52s'])
          ? $num(($a['preco'] - $a['minima_52s']) / ($a['maxima_52s'] - $a['minima_52s']) * 100, 0) . '%'
          : '—';
      $volRel = ($a['volume'] !== null && $a['volume_medio']) ? $num($a['volume'] / $a['volume_medio']) . '×' : '—';
      $nivel2 = 'abertura ' . $preco($a['abertura']) . ' · 52 sem. ' . $pos52
          . ' · volume ' . ($volRel === '—' ? '—' : $volRel . ' da média');
      $nivel3 = $qtd($a['quantidade']) . ' cotas × PM ' . $preco($a['preco_medio']) . ' → ';
      $provento = $a['ultimo_dividendo'] !== null
          ? 'último provento ' . $preco($a['ultimo_dividendo'])
              . ($a['ultimo_dividendo_data'] ? ' (' . \Illuminate\Support\Carbon::parse($a['ultimo_dividendo_data'])->format('d/m/Y') . ')' : '')
          : 'sem provento registrado';
      $direita2 = $ok
          ? 'DY ' . ($a['dividend_yield'] !== null ? $num($a['dividend_yield']) . '%' : '—')
              . ' · P/L ' . $num($a['preco_lucro'])
          : 'sem cotação nesta coleta · última ' . $hm($a['capturado_em']);
    @endphp
    <g opacity="{{ $ok ? 1 : 0.45 }}">
      @if ($i % 2 === 1)
        <rect x="{{ $P - 16 }}" y="{{ $y0 }}" width="{{ $W - 2 * $P + 32 }}" height="{{ $hLinha }}" rx="12" fill="{{ $c['surface'] }}"/>
      @endif

      {{-- Nível 1: ticker, nome, preço, variação do dia (%) e da posição (R$) --}}
      <text x="{{ $P }}" y="{{ $y0 + 40 }}" font-size="26" font-weight="700" fill="{{ $c['text'] }}">{{ $ticker($a['ticker']) }}</text>
      <text x="{{ $P + 130 }}" y="{{ $y0 + 40 }}" font-size="17" fill="{{ $c['text3'] }}">{{ \Illuminate\Support\Str::limit($a['nome'] ?? '', 18) }}</text>
      <text x="{{ $W - $P - 420 }}" y="{{ $y0 + 40 }}" font-size="24" font-weight="700" text-anchor="end" fill="{{ $c['text'] }}">{{ $preco($a['preco']) }}</text>
      <text x="{{ $W - $P - 230 }}" y="{{ $y0 + 40 }}" font-size="24" font-weight="700" text-anchor="end" fill="{{ $c[$tomD] }}">{{ $varPct($a['variacao_dia_pct']) }}</text>
      <text x="{{ $W - $P }}" y="{{ $y0 + 40 }}" font-size="22" font-weight="700" text-anchor="end" fill="{{ $c[$tomR] }}">{{ $varRs($a['variacao_dia_reais']) }}</text>

      {{-- Nível 2: abertura, faixa do dia com o preço, DY/P-L (ou aviso de sem cotação) --}}
      <text x="{{ $P }}" y="{{ $y0 + 66 }}" font-size="16" fill="{{ $c['text2'] }}">{{ $nivel2 }}</text>
      @if ($temFaixa)
        <rect x="{{ $xFaixa }}" y="{{ $y0 + 55 }}" width="{{ $wFaixa }}" height="6" rx="3" fill="{{ $c['border'] }}"/>
        <circle cx="{{ $xMarca }}" cy="{{ $y0 + 58 }}" r="5" fill="{{ $c['accent'] }}"/>
        <text x="{{ $xFaixa - 10 }}" y="{{ $y0 + 66 }}" font-size="14" text-anchor="end" fill="{{ $c['text3'] }}">mín {{ $brl($a['minima_dia']) }}</text>
        <text x="{{ $xFaixa + $wFaixa + 10 }}" y="{{ $y0 + 66 }}" font-size="14" fill="{{ $c['text3'] }}">máx {{ $brl($a['maxima_dia']) }}</text>
      @endif
      <text x="{{ $W - $P }}" y="{{ $y0 + 66 }}" font-size="16" text-anchor="end" fill="{{ $ok ? $c['text3'] : $c['text2'] }}">{{ $direita2 }}</text>

      {{-- Nível 3: posição (cotas × PM → valorização) e último provento --}}
      <text x="{{ $P }}" y="{{ $y0 + 92 }}" font-size="16" fill="{{ $c['text3'] }}">{{ $nivel3 }}<tspan fill="{{ $c[$tomV] }}" font-weight="700">{{ $varPct($a['valorizacao_pct']) }}</tspan></text>
      <text x="{{ $W - $P }}" y="{{ $y0 + 92 }}" font-size="16" text-anchor="end" fill="{{ $c['text3'] }}">{{ $provento }}</text>
    </g>
  @endforeach

  @if ($ocultos)
    <text x="{{ $P }}" y="{{ $yLista + $n * $hLinha + 36 }}" font-size="18" fill="{{ $c['text3'] }}">+{{ $ocultos }} {{ $ocultos === 1 ? 'ativo' : 'ativos' }} no painel</text>
  @endif

  {{-- Rodapé --}}
  <line x1="{{ $P }}" y1="{{ $yRodape }}" x2="{{ $W - $P }}" y2="{{ $yRodape }}" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $P }}" y="{{ $yRodape + 40 }}" font-size="16" fill="{{ $c['text3'] }}">Coleta #{{ $coleta['id'] }} · {{ $coleta['ativos_ok'] }} ok · {{ $coleta['ativos_falha'] ?? 0 }} com falha</text>
  <text x="{{ $W - $P }}" y="{{ $yRodape + 40 }}" font-size="16" text-anchor="end" fill="{{ $c['text3'] }}">posição pelas movimentações até hoje</text>
</svg>
