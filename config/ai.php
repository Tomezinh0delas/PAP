<?php
declare(strict_types=1);

$loonaAiConfig = [
    'provider' => 'openai',
    'model' => getenv('LOONA_AI_MODEL') ?: 'gpt-5.5',
    'title_model' => getenv('LOONA_AI_TITLE_MODEL') ?: (getenv('LOONA_AI_MODEL') ?: 'gpt-5.5'),
    'api_key' => getenv('OPENAI_API_KEY') ?: '',
    'endpoint' => getenv('OPENAI_API_ENDPOINT') ?: 'https://api.openai.com/v1/responses',
    'timeout' => (int) (getenv('LOONA_AI_TIMEOUT') ?: 45),
];

$loonaAiLocalConfig = __DIR__ . '/ai.local.php';
if (is_file($loonaAiLocalConfig)) {
    $override = require $loonaAiLocalConfig;
    if (is_array($override)) {
        $loonaAiConfig = array_replace($loonaAiConfig, $override);
    }
}
