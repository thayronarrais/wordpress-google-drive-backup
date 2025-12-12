<?php
/**
 * Gera o token de acesso do Google Drive (token.json)
 * Use apenas uma vez, depois o backup funcionará sozinho
 */

$credentialsPath = __DIR__ . '/credentials.json';
$tokenPath = __DIR__ . '/token.json';

// === Passo 1: Lê credenciais ===
if (!file_exists($credentialsPath)) {
    die("❌ credentials.json não encontrado. Faça o download do Google Cloud Console.\n");
}

$creds = json_decode(file_get_contents($credentialsPath), true);
$client_id = $creds['installed']['client_id'] ?? $creds['web']['client_id'];
$client_secret = $creds['installed']['client_secret'] ?? $creds['web']['client_secret'];
$redirect_uri = 'http://localhost' ?? 'urn:ietf:wg:oauth:2.0:oob';

// === Passo 2: Gera link de autorização ===
$scope = 'https://www.googleapis.com/auth/drive.file';
$auth_url = "https://accounts.google.com/o/oauth2/auth?" . http_build_query([
    'response_type' => 'code',
    'client_id' => $client_id,
    'redirect_uri' => $redirect_uri,
    'scope' => $scope,
    'access_type' => 'offline',
    'prompt' => 'consent'
]);

echo "🌐 Acesse este link no seu navegador e autorize o acesso:\n$auth_url\n\n";
echo "👉 Depois de autorizar, copie o CÓDIGO DE AUTORIZAÇÃO e cole aqui:\n\n";
echo "Código: ";
$code = trim(fgets(STDIN));

// === Passo 3: Troca o código por um token ===
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => 'https://oauth2.googleapis.com/token',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => [
        'code' => $code,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri' => $redirect_uri,
        'grant_type' => 'authorization_code'
    ]
]);
$response = curl_exec($ch);
if (!$response) die("❌ Erro na requisição: " . curl_error($ch) . "\n");
curl_close($ch);

$token = json_decode($response, true);
if (isset($token['access_token'])) {
    file_put_contents($tokenPath, json_encode($token, JSON_PRETTY_PRINT));
    echo "✅ Token salvo em: {$tokenPath}\n";
    echo "Agora você pode executar backup-wp.php normalmente.\n";
} else {
    echo "❌ Erro ao gerar token: " . $response . "\n";
}
