<?php

namespace Tests\Unit\Config;

use Tests\Support\AmbienteTelegram;
use Tests\TestCase;

// Nomes das variáveis do Telegram (commit f5f6d40): o Laravel lê só os novos, sem fallback
// para os antigos. Os valores são fictícios e o .env da máquina não entra no teste.
class TelegramVariaveisTest extends TestCase
{
    use AmbienteTelegram;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararAmbienteTelegram();
    }

    protected function tearDown(): void
    {
        $this->restaurarAmbienteTelegram();
        parent::tearDown();
    }

    private function servicosTelegram(): array
    {
        $servicos = require config_path('services.php');

        return $servicos['telegram'];
    }

    public function test_sem_nenhuma_variavel_o_telegram_fica_vazio_e_desligado(): void
    {
        $this->ambiente([]);
        $telegram = $this->servicosTelegram();
        $log = $this->logTelegramDoAmbiente();

        $this->assertNull($telegram['token']);
        $this->assertNull($telegram['chat_id']);
        $this->assertFalse($telegram['cotacoes_carteira']);
        $this->assertNull($log['apiKey']);
        $this->assertNull($log['channel']);
    }

    public function test_token_le_so_TELEGRAM_BOT_TOKEN(): void
    {
        $this->ambiente(['TELEGRAM_API_KEY' => 'valor-antigo']);
        $this->assertNull($this->servicosTelegram()['token']);

        $this->ambiente(['TELEGRAM_BOT_TOKEN' => 'valor-novo']);
        $this->assertSame('valor-novo', $this->servicosTelegram()['token']);
    }

    public function test_chat_id_le_so_TELEGRAM_CHANNEL_ID(): void
    {
        $this->ambiente(['TELEGRAM_CHAT_ID' => '-100-antigo']);
        $this->assertNull($this->servicosTelegram()['chat_id']);

        $this->ambiente(['TELEGRAM_CHANNEL_ID' => '-100-novo']);
        $this->assertSame('-100-novo', $this->servicosTelegram()['chat_id']);
    }

    public function test_cotacoes_carteira_le_so_TELEGRAM_COTACOES_CARTEIRA_ENABLED(): void
    {
        $this->ambiente(['TELEGRAM_COTACOES_CARTEIRA' => 'true']);
        $this->assertFalse($this->servicosTelegram()['cotacoes_carteira']);

        $this->ambiente(['TELEGRAM_COTACOES_CARTEIRA_ENABLED' => 'true']);
        $this->assertTrue($this->servicosTelegram()['cotacoes_carteira']);

        $this->ambiente(['TELEGRAM_COTACOES_CARTEIRA_ENABLED' => 'false']);
        $this->assertFalse($this->servicosTelegram()['cotacoes_carteira']);
    }

    public function test_canal_de_log_telegram_usa_os_nomes_novos(): void
    {
        $this->ambiente(['TELEGRAM_API_KEY' => 'valor-antigo', 'TELEGRAM_CHAT_ID' => '-100-antigo']);
        $log = $this->logTelegramDoAmbiente();
        $this->assertNull($log['apiKey']);
        $this->assertNull($log['channel']);

        $this->ambiente(['TELEGRAM_BOT_TOKEN' => 'valor-novo', 'TELEGRAM_CHANNEL_ID' => '-100-novo']);
        $log = $this->logTelegramDoAmbiente();
        $this->assertSame('valor-novo', $log['apiKey']);
        $this->assertSame('-100-novo', $log['channel']);
    }
}
