<?php

namespace Tests\Feature\Console;

use App\Services\AnaliseCarteiraService;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use ReflectionFunction;
use ReflectionProperty;
use Tests\TestCase;

// Rotina agendada em routes/console.php: liga/desliga pela env, dias úteis e janela 10:00–20:10
// no horário de Brasília (as coletas vão de 10h a 19h30).
class CotacoesCarteiraAgendamentoTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    // Recarrega routes/console.php com o relógio do teste. O between() da rotina é avaliado
    // quando o arquivo é carregado, por isso a hora precisa estar fixada antes do carregamento.
    private function agendaEm(string $quando): Event
    {
        Carbon::setTestNow(Carbon::parse($quando, AnaliseCarteiraService::FUSO));
        Facade::clearResolvedInstances();
        $this->app->forgetInstance(Schedule::class);

        require base_path('routes/console.php');

        $evento = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $e) => str_contains((string) $e->command, 'carteira:cotacoes-telegram'));

        $this->assertNotNull($evento, 'A rotina carteira:cotacoes-telegram não está agendada.');

        return $evento;
    }

    // schedule:run faz isDue() (cron e ambiente) e depois filtersPass() (when, between, weekdays)
    private function dispara(Event $evento): bool
    {
        return $evento->isDue($this->app) && $evento->filtersPass($this->app);
    }

    public function test_dispara_em_dia_util_as_14h_quando_ligada(): void
    {
        config(['services.telegram.cotacoes_carteira' => true]);

        $this->assertTrue($this->dispara($this->agendaEm('2026-11-25 14:00:00'))); // quarta-feira
    }

    public function test_dispara_em_dia_util_no_fim_da_tarde_quando_ligada(): void
    {
        config(['services.telegram.cotacoes_carteira' => true]);

        // coletas vão até 19h30 de Brasília e a janela vai até 20h10
        $this->assertTrue($this->dispara($this->agendaEm('2026-11-25 18:00:00')));
    }

    public function test_nao_dispara_antes_das_10h_de_brasilia(): void
    {
        config(['services.telegram.cotacoes_carteira' => true]);

        $this->assertFalse($this->dispara($this->agendaEm('2026-11-25 09:30:00')));
    }

    public function test_nao_dispara_depois_das_20h10_nem_no_fim_de_semana(): void
    {
        config(['services.telegram.cotacoes_carteira' => true]);

        $this->assertFalse($this->dispara($this->agendaEm('2026-11-25 21:00:00')), 'depois de 20h10');
        $this->assertFalse($this->dispara($this->agendaEm('2026-11-28 14:00:00')), 'sábado');
    }

    public function test_nao_dispara_quando_desligada_pela_env(): void
    {
        config(['services.telegram.cotacoes_carteira' => false]);

        $this->assertFalse($this->dispara($this->agendaEm('2026-11-25 14:00:00')));
    }

    public function test_variavel_de_ambiente_false_desliga_a_rotina_e_true_liga(): void
    {
        // A config lê a env via env(): 'false' vira false e 'true' vira true
        $carregar = function (string $valor): bool {
            putenv("TELEGRAM_COTACOES_CARTEIRA={$valor}");
            try {
                $config = require config_path('services.php');
            } finally {
                putenv('TELEGRAM_COTACOES_CARTEIRA');
            }

            return $config['telegram']['cotacoes_carteira'];
        };

        $this->assertFalse($carregar('false'));
        $this->assertTrue($carregar('true'));
    }

    public function test_janela_da_rotina_e_calculada_no_fuso_da_b3(): void
    {
        config(['services.telegram.cotacoes_carteira' => true]);
        $evento = $this->agendaEm('2026-11-25 14:00:00');

        $janela = collect($this->filtros($evento))->first(
            fn ($filtro) => $filtro instanceof Closure
                && array_key_exists('startTime', (new ReflectionFunction($filtro))->getStaticVariables())
        );

        $this->assertNotNull($janela, 'A janela between() não foi encontrada nos filtros da rotina.');
        $inicio = (new ReflectionFunction($janela))->getStaticVariables()['startTime'];
        $this->assertSame(AnaliseCarteiraService::FUSO, $inicio->timezoneName);
    }

    public function test_rotina_roda_em_segundo_plano_sem_sobreposicao_e_no_fuso_da_b3(): void
    {
        $evento = $this->agendaEm('2026-11-25 14:00:00');

        $this->assertTrue($evento->runInBackground);
        $this->assertSame(AnaliseCarteiraService::FUSO, $evento->timezone);
        $this->assertSame(10, $evento->expiresAt);
    }

    /** @return array<int, mixed> */
    private function filtros(Event $evento): array
    {
        $propriedade = new ReflectionProperty(Event::class, 'filters');
        $propriedade->setAccessible(true);

        return $propriedade->getValue($evento);
    }
}
