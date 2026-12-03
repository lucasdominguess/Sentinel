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
    $fonte = "Inter, 'DejaVu Sans', 'Segoe UI', Arial, sans-serif";

    // Cartão de ativo: 3 zonas (mercado, números do dia, posição) com 264px de altura e 14px de respiro
    $hCard = 264;
    $pitch = $hCard + 14;
    $xi = $P + 40;          // início do conteúdo do cartão
    $xr = $W - $P - 28;     // fim do conteúdo do cartão
    $yLista = 712;
    $hLista = $n === 0 ? 120 : $n * $pitch;
    $yRodape = $yLista + $hLista + ($ocultos ? 64 : 0) + 20;
    $H = $yRodape + 72;

    // Formatação: mesma saída de BannerAnalise (tom, rs, pct, brl, ticker), com seta e sinal em todas as variações
    $tom = fn (?float $v) => $v === null ? 'flat' : (round($v, 2) > 0 ? 'up' : (round($v, 2) < 0 ? 'down' : 'flat'));
    $seta = ['up' => '▲ ', 'down' => '▼ ', 'flat' => ''];
    $sinal = ['up' => '+', 'down' => '−', 'flat' => ''];
    $brl = fn (?float $v) => $v === null ? '—' : number_format(abs($v), 2, ',', '.');
    $preco = fn (?float $v) => $v === null ? '—' : 'R$ ' . $brl($v);
    $varRs = fn (?float $v) => $v === null ? '—' : $seta[$tom($v)] . $sinal[$tom($v)] . 'R$ ' . $brl($v);
    $varPct = fn (?float $v) => $v === null ? '—' : $seta[$tom($v)] . $sinal[$tom($v)] . number_format(abs($v), 2, ',', '.') . '%';
    $num = fn (?float $v, int $casas = 1) => $v === null ? '—' : number_format($v, $casas, ',', '.');
    $qtd = fn (?float $v) => $v === null ? '—' : number_format($v, floor($v) == $v ? 0 : 2, ',', '.');
    $ticker = fn (string $t) => str_contains($t, '.') ? \Illuminate\Support\Str::beforeLast($t, '.') : $t;
    $hm = fn (?string $ts) => $ts ? \Illuminate\Support\Carbon::parse($ts)->format('H:i') : '—';

    $tituloColeta = 'Coleta das ' . str_replace(':', 'h', $hora);
    $subtitulo = \Illuminate\Support\Carbon::parse($data)->locale('pt_BR')->isoFormat('dddd, D [de] MMMM');
    $t = $totais;
    $tomDia = $tom($t['variacao_dia']);
    $tomVal = $tom($t['valorizacao']);
    $completa = $t['atualizados'] >= $t['total'];

    // Barra de altas × quedas (proporção entre os dois; cinza quando não há nenhum)
    $wBarra = $W - 2 * $P - 80;
    $movidos = $t['altas'] + $t['quedas'];
    $wAltas = $movidos > 0 ? round(($wBarra - 6) * $t['altas'] / $movidos) : 0;
    $wQuedas = $movidos > 0 ? ($wBarra - 6) - $wAltas : 0;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="{{ $W }}" height="{{ $H }}" viewBox="0 0 {{ $W }} {{ $H }}" font-family="{{ $fonte }}">
  <defs>
    {{-- Brilho suave do tom do dia no cartão: derivado das cores de alta/queda/neutro --}}
    @foreach (['up', 'down', 'flat'] as $k)
      <linearGradient id="tom-{{ $k }}" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stop-color="{{ $c[$k] }}" stop-opacity="0.13"/>
        <stop offset="0.55" stop-color="{{ $c[$k] }}" stop-opacity="0"/>
      </linearGradient>
    @endforeach
  </defs>
  <rect width="{{ $W }}" height="{{ $H }}" fill="{{ $c['bg'] }}"/>
  <rect width="{{ $W }}" height="6" fill="{{ $c['accent'] }}"/>

  {{-- Cabeçalho --}}
  <text x="{{ $P }}" y="72" font-size="20" font-weight="700" letter-spacing="3" fill="{{ $c['accent'] }}">SENTINEL · CARTEIRA AO VIVO</text>
  <text x="{{ $P }}" y="130" font-size="46" font-weight="700" fill="{{ $c['text'] }}">{{ $tituloColeta }}</text>
  <text x="{{ $P }}" y="168" font-size="22" fill="{{ $c['text3'] }}">{{ $subtitulo }}</text>
  <rect x="{{ $W - $P - 400 }}" y="94" width="400" height="48" rx="24" fill="{{ $completa ? $c['accent'] : $c['down'] }}" fill-opacity="0.14" stroke="{{ $completa ? $c['accent'] : $c['down'] }}" stroke-opacity="0.45" stroke-width="2"/>
  <text x="{{ $W - $P - 200 }}" y="127" font-size="21" font-weight="600" text-anchor="middle" fill="{{ $completa ? $c['accent'] : $c['down'] }}">{{ $t['atualizados'] }} de {{ $t['total'] }} ativos atualizados</text>

  {{-- Resumo da carteira: patrimônio em destaque, depois dia e vs. preço médio lado a lado, depois altas × quedas --}}
  <rect x="{{ $P }}" y="196" width="{{ $W - 2 * $P }}" height="446" rx="28" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
  <text x="{{ $P + 40 }}" y="244" font-size="18" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">PATRIMÔNIO</text>
  <text x="{{ $P + 40 }}" y="316" font-size="62" font-weight="700" fill="{{ $c['text'] }}">{{ $preco($t['patrimonio']) }}</text>
  <text x="{{ $P + 40 }}" y="356" font-size="21" fill="{{ $c['text3'] }}">a preço da coleta · investido {{ $preco($t['investido']) }}</text>

  <line x1="{{ $P + 40 }}" y1="384" x2="{{ $W - $P - 40 }}" y2="384" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <line x1="{{ $W / 2 }}" y1="408" x2="{{ $W / 2 }}" y2="514" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $P + 40 }}" y="426" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">VARIAÇÃO DO DIA</text>
  <text x="{{ $P + 40 }}" y="472" font-size="32" font-weight="700" fill="{{ $c[$tomDia] }}">{{ $varRs($t['variacao_dia']) }}</text>
  <text x="{{ $P + 40 }}" y="510" font-size="26" font-weight="700" fill="{{ $c[$tomDia] }}">{{ $varPct($t['variacao_dia_pct']) }}</text>
  <text x="{{ $W / 2 + 36 }}" y="426" font-size="17" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">VS. PREÇO MÉDIO</text>
  <text x="{{ $W / 2 + 36 }}" y="472" font-size="32" font-weight="700" fill="{{ $c[$tomVal] }}">{{ $varRs($t['valorizacao']) }}</text>
  <text x="{{ $W / 2 + 36 }}" y="510" font-size="26" font-weight="700" fill="{{ $c[$tomVal] }}">{{ $varPct($t['valorizacao_pct']) }}</text>

  <line x1="{{ $P + 40 }}" y1="538" x2="{{ $W - $P - 40 }}" y2="538" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $P + 40 }}" y="580" font-size="24" font-weight="700" fill="{{ $c['text2'] }}"><tspan fill="{{ $c['up'] }}">▲ {{ $t['altas'] }} em alta</tspan> · <tspan fill="{{ $c['down'] }}">▼ {{ $t['quedas'] }} em queda</tspan></text>
  @if ($movidos > 0)
    @if ($t['altas'] > 0)
      <rect x="{{ $P + 40 }}" y="600" width="{{ $wAltas }}" height="14" rx="7" fill="{{ $c['up'] }}"/>
    @endif
    @if ($t['quedas'] > 0)
      <rect x="{{ $P + 40 + $wBarra - $wQuedas }}" y="600" width="{{ $wQuedas }}" height="14" rx="7" fill="{{ $c['down'] }}"/>
    @endif
  @else
    <rect x="{{ $P + 40 }}" y="600" width="{{ $wBarra }}" height="14" rx="7" fill="{{ $c['border'] }}"/>
  @endif

  {{-- Lista --}}
  <text x="{{ $P }}" y="{{ $yLista - 22 }}" font-size="18" font-weight="600" letter-spacing="2" fill="{{ $c['text3'] }}">ATIVOS</text>

  @if ($n === 0)
    <rect x="{{ $P }}" y="{{ $yLista }}" width="{{ $W - 2 * $P }}" height="{{ $hLista - 14 }}" rx="24" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
    <text x="{{ $W / 2 }}" y="{{ $yLista + 66 }}" font-size="24" text-anchor="middle" fill="{{ $c['text3'] }}">Nenhum ativo da carteira nesta coleta.</text>
  @endif

  {{-- Um cartão por ativo: (1) ticker, nome, preço, variação do dia; (2) abertura, mín, máx, volume, DY, P/L; (3) posição e provento --}}
  @foreach ($ativos as $i => $a)
    @php
      $y0 = $yLista + $i * $pitch;
      $ok = (bool) $a['atualizado'];
      $tomD = $tom($a['variacao_dia_pct']);
      $tomR = $tom($a['variacao_dia_reais']);
      $tomV = $tom($a['valorizacao_pct']);
      $volRel = ($a['volume'] !== null && $a['volume_medio']) ? $num($a['volume'] / $a['volume_medio']) . '× da média' : '—';
      $provento = $a['ultimo_dividendo'] !== null
          ? 'último provento ' . $preco($a['ultimo_dividendo'])
              . ($a['ultimo_dividendo_data'] ? ' · ' . \Illuminate\Support\Carbon::parse($a['ultimo_dividendo_data'])->format('d/m/Y') : '')
          : 'sem provento registrado';
      $celulas = $ok ? [
          [0, 'ABERTURA', $brl($a['abertura'])],
          [152, 'MÍN. DIA', $brl($a['minima_dia'])],
          [304, 'MÁX. DIA', $brl($a['maxima_dia'])],
          [456, 'VOLUME', $volRel],
      ] : [];
      $celulas[] = [684, 'DY', $a['dividend_yield'] !== null ? $num($a['dividend_yield']) . '%' : '—'];
      $celulas[] = [804, 'P/L', $num($a['preco_lucro'])];
    @endphp
    <g opacity="{{ $ok ? 1 : 0.45 }}">
      <rect x="{{ $P }}" y="{{ $y0 }}" width="{{ $W - 2 * $P }}" height="{{ $hCard }}" rx="24" fill="{{ $c['surface'] }}" stroke="{{ $c['border'] }}" stroke-width="2"/>
      @if ($ok)
        <rect x="{{ $P }}" y="{{ $y0 }}" width="{{ $W - 2 * $P }}" height="{{ $hCard }}" rx="24" fill="url(#tom-{{ $tomD }})"/>
      @endif
      <rect x="{{ $P + 16 }}" y="{{ $y0 + 24 }}" width="6" height="130" rx="3" fill="{{ $ok ? $c[$tomD] : $c['border'] }}"/>

      {{-- Zona 1: ticker e nome à esquerda, preço ao centro, variação do dia (% e R$ da posição) à direita --}}
      <text x="{{ $xi }}" y="{{ $y0 + 56 }}" font-size="36" font-weight="700" fill="{{ $c['text'] }}">{{ $ticker($a['ticker']) }}</text>
      <text x="{{ $xi }}" y="{{ $y0 + 88 }}" font-size="20" fill="{{ $c['text3'] }}">{{ \Illuminate\Support\Str::limit($a['nome'] ?? '', 24, '…') }}</text>
      <text x="690" y="{{ $y0 + 56 }}" font-size="32" font-weight="700" text-anchor="end" fill="{{ $c['text'] }}">{{ $preco($a['preco']) }}</text>
      <text x="{{ $xr }}" y="{{ $y0 + 56 }}" font-size="32" font-weight="700" text-anchor="end" fill="{{ $c[$tomD] }}">{{ $varPct($a['variacao_dia_pct']) }}</text>
      <text x="{{ $xr }}" y="{{ $y0 + 88 }}" font-size="24" font-weight="700" text-anchor="end" fill="{{ $c[$tomR] }}">{{ $varRs($a['variacao_dia_reais']) }}</text>

      <line x1="{{ $xi }}" y1="{{ $y0 + 108 }}" x2="{{ $xr }}" y2="{{ $y0 + 108 }}" stroke="{{ $c['divider'] }}" stroke-width="2"/>

      {{-- Zona 2: números do dia; sem cotação, o aviso ocupa o lugar de abertura/mín/máx/volume --}}
      @if (!$ok)
        <text x="{{ $xi }}" y="{{ $y0 + 140 }}" font-size="16" font-weight="600" letter-spacing="1.2" fill="{{ $c['text3'] }}">STATUS</text>
        <text x="{{ $xi }}" y="{{ $y0 + 172 }}" font-size="21" font-weight="600" fill="{{ $c['text'] }}">sem cotação nesta coleta · última {{ $hm($a['capturado_em']) }}</text>
      @endif
      @foreach ($celulas as [$dx, $rotulo, $valor])
        <text x="{{ $xi + $dx }}" y="{{ $y0 + 140 }}" font-size="16" font-weight="600" letter-spacing="1.2" fill="{{ $c['text3'] }}">{{ $rotulo }}</text>
        <text x="{{ $xi + $dx }}" y="{{ $y0 + 172 }}" font-size="22" font-weight="600" fill="{{ $c['text'] }}">{{ $valor }}</text>
      @endforeach

      {{-- Zona 3: faixa da posição (cotas × PM, valorização) e último provento --}}
      <rect x="{{ $P + 12 }}" y="{{ $y0 + 188 }}" width="{{ $W - 2 * $P - 24 }}" height="64" rx="14" fill="{{ $c['bg'] }}"/>
      <text x="{{ $xi }}" y="{{ $y0 + 216 }}" font-size="21" fill="{{ $c['text2'] }}">{{ $qtd($a['quantidade']) }} cotas × PM {{ $preco($a['preco_medio']) }}</text>
      <text x="{{ $xr }}" y="{{ $y0 + 218 }}" font-size="24" font-weight="700" text-anchor="end" fill="{{ $c[$tomV] }}">{{ $varPct($a['valorizacao_pct']) }}</text>
      <text x="{{ $xi }}" y="{{ $y0 + 243 }}" font-size="19" fill="{{ $c['text3'] }}">{{ $provento }}</text>
    </g>
  @endforeach

  @if ($ocultos)
    <text x="{{ $W / 2 }}" y="{{ $yLista + $n * $pitch + 30 }}" font-size="22" font-weight="600" text-anchor="middle" fill="{{ $c['text2'] }}">+{{ $ocultos }} {{ $ocultos === 1 ? 'ativo' : 'ativos' }} no painel</text>
  @endif

  {{-- Rodapé --}}
  <line x1="{{ $P }}" y1="{{ $yRodape }}" x2="{{ $W - $P }}" y2="{{ $yRodape }}" stroke="{{ $c['divider'] }}" stroke-width="2"/>
  <text x="{{ $P }}" y="{{ $yRodape + 42 }}" font-size="18" fill="{{ $c['text3'] }}">Coleta #{{ $coleta['id'] }} · {{ $coleta['ativos_ok'] }} ok · {{ $coleta['ativos_falha'] ?? 0 }} com falha</text>
  <text x="{{ $W - $P }}" y="{{ $yRodape + 42 }}" font-size="18" text-anchor="end" fill="{{ $c['text3'] }}">posição pelas movimentações até hoje</text>
</svg>
