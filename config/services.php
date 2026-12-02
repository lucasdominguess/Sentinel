<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/api/auth/google/callback'),
    ],

    // Banner da análise da carteira (carteira:analise-telegram). TELEGRAM_API_KEY é o
    // nome antigo da variável, aceito enquanto o .env não for atualizado.
    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN', env('TELEGRAM_API_KEY')),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        // Conversor SVG → PNG (pacote librsvg2-bin no Linux)
        'rsvg' => env('RSVG_CONVERT_BIN', 'rsvg-convert'),
        // Imagem das cotações da carteira após cada coleta (carteira:cotacoes-telegram)
        'cotacoes_carteira' => (bool) env('TELEGRAM_COTACOES_CARTEIRA', false),
    ],

    'siga' => [
        'url' => env('SIGA_URL', 'https://ws.siga.prodam/smsservices/services/PessoaService?wsdl'),
        'url_profissional' => env('SIGA_URL_PROFISSIONAL', 'https://ws.siga.prodam/smsservices/services/ProfissionalService?wsdl'),
        'username' => env('SIGA_USERNAME'),
        'password' => env('SIGA_PASSWORD'),
        'sistema' => env('SIGA_SISTEMA'),
    ],

];
