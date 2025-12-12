<?php
/**
 * Renova o access token usando o refresh token
 */
function refreshAccessToken($token_path) {
    $token = json_decode(file_get_contents($token_path), true);

    if (!isset($token['refresh_token'])) {
        echo "   ❌ Erro: Refresh token não encontrado\n";
        return null;
    }

    // Load OAuth credentials from credentials.json
    $credentials_path = dirname($token_path) . '/credentials.json';
    if (!file_exists($credentials_path)) {
        echo "   ❌ Error: credentials.json not found at $credentials_path\n";
        return null;
    }
    $credentials = json_decode(file_get_contents($credentials_path), true);
    $client_id = $credentials['web']['client_id'];
    $client_secret = $credentials['web']['client_secret'];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://oauth2.googleapis.com/token");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'refresh_token' => $token['refresh_token'],
        'grant_type' => 'refresh_token'
    ]));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode != 200) {
        echo "   ❌ Erro ao renovar token (HTTP $httpCode)\n";
        return null;
    }

    $newToken = json_decode($response, true);

    if (!isset($newToken['access_token'])) {
        echo "   ❌ Erro: Novo token não recebido\n";
        return null;
    }

    // Atualiza o token.json com o novo access_token
    $token['access_token'] = $newToken['access_token'];
    $token['expires_in'] = $newToken['expires_in'];
    file_put_contents($token_path, json_encode($token, JSON_PRETTY_PRINT));

    echo "   🔄 Token de acesso renovado com sucesso\n";
    return $newToken['access_token'];
}

/**
 * Busca ou cria uma pasta no Google Drive
 */
function getOrCreateFolder($folderName, $parentId, $accessToken) {
    // Busca pasta existente
    $query = "name='$folderName' and '$parentId' in parents and mimeType='application/vnd.google-apps.folder' and trashed=false";
    $url = "https://www.googleapis.com/drive/v3/files?q=" . urlencode($query) . "&fields=files(id,name)";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken"
    ]);

    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);

    // Se encontrou, retorna ID
    if (!empty($data['files'])) {
        return $data['files'][0]['id'];
    }

    // Se não encontrou, cria a pasta
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://www.googleapis.com/drive/v3/files");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken",
        "Content-Type: application/json"
    ]);

    $folderMeta = json_encode([
        'name' => $folderName,
        'mimeType' => 'application/vnd.google-apps.folder',
        'parents' => [$parentId]
    ]);

    curl_setopt($ch, CURLOPT_POSTFIELDS, $folderMeta);
    $response = curl_exec($ch);
    $folder = json_decode($response, true);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // HTTP 200 e 201 são ambos sucesso para criação de pasta
    if ($httpCode != 200 && $httpCode != 201) {
        echo "   ❌ Erro ao criar pasta '$folderName' (HTTP $httpCode)\n";
        if (isset($folder['error']['message'])) {
            echo "   ❌ Google API: {$folder['error']['message']}\n";
        }
        return null;
    }

    if (!isset($folder['id'])) {
        echo "   ❌ Erro: Resposta da API não contém ID da pasta\n";
        echo "   🔍 Debug: Resposta HTTP $httpCode\n";
        echo "   🔍 Debug: Resposta JSON: " . substr(json_encode($folder), 0, 200) . "\n";
        return null;
    }

    echo "   📁 Pasta criada: $folderName\n";
    return $folder['id'];
}

/**
 * Lista e remove backups antigos (mantém apenas os 7 mais recentes)
 */
function cleanupOldBackups($folderId, $accessToken, $maxBackups = 7) {
    // Lista todos os arquivos .zip na pasta
    $query = "'$folderId' in parents and name contains '.zip' and trashed=false";
    $url = "https://www.googleapis.com/drive/v3/files?q=" . urlencode($query)
         . "&fields=files(id,name,createdTime)&orderBy=createdTime desc";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken"
    ]);

    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);

    $totalFiles = empty($data['files']) ? 0 : count($data['files']);

    if ($totalFiles <= $maxBackups) {
        echo "   ✓ Backups no Drive: $totalFiles (nenhuma limpeza necessária)\n";
        return;
    }

    // Remove backups antigos (mantém apenas os primeiros $maxBackups)
    $toRemove = array_slice($data['files'], $maxBackups);
    echo "   🗑️  Removendo " . count($toRemove) . " backup(s) antigo(s) do Drive...\n";

    foreach ($toRemove as $file) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.googleapis.com/drive/v3/files/{$file['id']}");
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer $accessToken"
        ]);

        curl_exec($ch);
        curl_close($ch);

        echo "      - {$file['name']}\n";
    }

    echo "   ✓ Mantidas apenas as últimas 7 versões no Drive\n";
}

/**
 * Upload para Google Drive com estrutura de pastas (usando resumable upload)
 */
function uploadToDrive($filePath, $token_path, $siteName, $year, $month, $dateDrive) {
    echo "   🔧 Debug: Iniciando função uploadToDrive...\n";
    flush();

    if (!file_exists($token_path)) {
        echo "   ❌ Erro: Arquivo token.json não encontrado em $token_path\n";
        return;
    }

    echo "   🔧 Debug: Lendo token de acesso...\n";
    flush();

    $token = json_decode(file_get_contents($token_path), true);
    if (!isset($token['access_token'])) {
        echo "   ❌ Erro: Token de acesso inválido ou não encontrado\n";
        return;
    }

    // Tenta renovar o token (sempre renova para garantir que está válido)
    echo "   🔄 Renovando token de acesso...\n";
    flush();
    $accessToken = refreshAccessToken($token_path);

    if (!$accessToken) {
        echo "   ❌ Erro: Falha ao renovar token de acesso\n";
        return;
    }

    echo "   🔧 Debug: Criando estrutura de pastas...\n";
    flush();

    // Cria estrutura de pastas: SiteName/Year/Month
    $rootId = getOrCreateFolder($siteName, 'root', $accessToken);
    if (!$rootId) {
        echo "   ❌ Erro: Falha ao criar/obter pasta raiz\n";
        return;
    }

    $yearId = getOrCreateFolder($year, $rootId, $accessToken);
    if (!$yearId) {
        echo "   ❌ Erro: Falha ao criar/obter pasta do ano\n";
        return;
    }

    $monthId = getOrCreateFolder($month, $yearId, $accessToken);
    if (!$monthId) {
        echo "   ❌ Erro: Falha ao criar/obter pasta do mês\n";
        return;
    }

    echo "   🔧 Debug: Estrutura de pastas criada\n";
    flush();

    // Nome do arquivo no Drive (sem hora)
    $fileName = $dateDrive . '.zip';
    $fileSize = filesize($filePath);

    // Prepara upload do arquivo
    echo "   📤 Preparando upload resumable... (" . formatBytes($fileSize) . ")\n";

    // Passo 1: Inicia sessão de upload resumable
    $meta = [
        'name' => $fileName,
        'parents' => [$monthId]
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken",
        "Content-Type: application/json; charset=UTF-8",
        "X-Upload-Content-Type: application/zip",
        "X-Upload-Content-Length: $fileSize"
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($meta));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    echo "   🔍 Debug: HTTP Code do upload resumable: $httpCode\n";

    if ($httpCode != 200) {
        echo "   ❌ Erro ao iniciar upload resumable (HTTP $httpCode)\n";
        if (!empty($curlError)) {
            echo "   ❌ Erro cURL: $curlError\n";
        }
        // Mostra parte da resposta para debug
        $responseBody = preg_replace('/^.*\r\n\r\n/s', '', $response);
        if (!empty($responseBody)) {
            $decoded = json_decode($responseBody, true);
            if (isset($decoded['error']['message'])) {
                echo "   ❌ Google API: {$decoded['error']['message']}\n";
            } else {
                echo "   🔍 Debug: Resposta: " . substr($responseBody, 0, 300) . "\n";
            }
        }
        return;
    }

    // Extrai a URL da sessão de upload (case-insensitive)
    preg_match('/location: (.+)/i', $response, $matches);
    if (empty($matches[1])) {
        echo "   ❌ Erro: Não foi possível obter URL de upload\n";
        echo "   🔍 Debug: Resposta HTTP não contém Location header\n";
        echo "   🔍 Debug: Primeiros 500 chars da resposta:\n";
        echo "   " . substr($response, 0, 500) . "\n";
        return;
    }
    $uploadUrl = trim($matches[1]);

    // Passo 2: Upload do arquivo em chunks
    echo "   ⬆️  Enviando para: $siteName/$year/$month/$fileName\n";
    $upload_start = microtime(true);

    $chunkSize = 10 * 1024 * 1024; // 10 MB por chunk
    $handle = fopen($filePath, 'rb');
    $uploaded = 0;
    $lastPercent = 0;

    while (!feof($handle)) {
        $chunk = fread($handle, $chunkSize);
        $chunkLen = strlen($chunk);
        $rangeStart = $uploaded;
        $rangeEnd = $uploaded + $chunkLen - 1;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $uploadUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Length: $chunkLen",
            "Content-Range: bytes $rangeStart-$rangeEnd/$fileSize"
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $chunk);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300); // 5 minutos por chunk

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode != 200 && $httpCode != 201 && $httpCode != 308) {
            echo "\n   ❌ Erro ao enviar chunk (HTTP $httpCode)\n";
            if (!empty($curlError)) {
                echo "   ❌ Erro cURL: $curlError\n";
            }
            if (!empty($response)) {
                $decoded = json_decode($response, true);
                if (isset($decoded['error']['message'])) {
                    echo "   ❌ Google API: {$decoded['error']['message']}\n";
                }
            }
            fclose($handle);
            return;
        }

        $uploaded += $chunkLen;
        $percent = floor(($uploaded / $fileSize) * 100);

        // Atualiza barra de progresso a cada 5%
        if ($percent >= $lastPercent + 5 || $uploaded >= $fileSize) {
            $bar = str_repeat('█', floor($percent / 2)) . str_repeat('░', 50 - floor($percent / 2));
            $uploadedMB = formatBytes($uploaded);
            $totalMB = formatBytes($fileSize);
            echo "\r      [$bar] $percent% ($uploadedMB/$totalMB)";
            flush();
            $lastPercent = $percent;
        }
    }

    fclose($handle);
    echo "\n";

    $upload_time = round(microtime(true) - $upload_start, 2);
    $speed = $fileSize / (microtime(true) - $upload_start);
    echo "   ✅ Upload concluído (" . formatBytes($speed) . "/s em {$upload_time}s)\n";

    // Limpa backups antigos (mantém apenas 7)
    cleanupOldBackups($monthId, $accessToken, 7);
}

// Fim do arquivo
