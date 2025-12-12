<?php
/**
 * Backup WordPress (arquivos + base) e envia para Google Drive
 */

// Configurações para lidar com arquivos grandes
@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '512M');
@set_time_limit(0);

date_default_timezone_set('Europe/Lisbon');

// === FUNÇÕES AUXILIARES ===
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// === CONFIGURAÇÕES ===
$db_host = 'localhost';
$db_user = 'your_database_user';
$db_pass = 'your_database_password';
$db_name = 'your_database_name';
$backup_dir = dirname(__DIR__) . '/backup'; // Pasta superior: ../backup
$max_backups = 7; // Número máximo de backups a manter
$site_name = 'BackupBTGViagens'; // Nome da pasta raiz no Google Drive
$wp_path = __DIR__; // ou __DIR__ . '/wp-content' se quiser só a pasta de uploads
$token_path = __DIR__ . '/token.json';

// Formato de data para local (com hora) e Google Drive (sem hora)
$date_local = date('Y-m-d-H-i'); // 2025-11-07-18-57
$date_drive = date('Y-m-d'); // 2025-11-07
$year = date('Y'); // 2025
$month_names = [
    '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril',
    '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto',
    '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'
];
$month = $month_names[date('m')]; // Novembro

$backup_file = $backup_dir . '/' . $date_local . '.zip';

// Variável para tracking de tempo
$start_time = microtime(true);

// === GARANTE DIRETÓRIO DE BACKUP ===
if (!is_dir($backup_dir)) mkdir($backup_dir, 0755, true);

echo "\n";
echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║          🚀 BACKUP WORDPRESS - BTG VIAGENS                ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n";
echo "\n";

// === 1. Backup do Banco de Dados ===
echo "📊 [1/5] Exportando base de dados...\n";
$step_start = microtime(true);

$db_file = $backup_dir . '/db-' . date('Y-m-d-His') . '.sql';
$mysqldump = "mysqldump --user={$db_user} --password='{$db_pass}' --host={$db_host} {$db_name} > {$db_file}";
system($mysqldump, $output);
if (!file_exists($db_file)) die("❌ Falha ao exportar banco de dados.\n");

$db_size = filesize($db_file);
$step_time = round(microtime(true) - $step_start, 2);
echo "   ✓ Base de dados exportada (" . formatBytes($db_size) . " em {$step_time}s)\n\n";

// === 2. Compacta arquivos ===
echo "📦 [2/5] Compactando arquivos...\n";
$step_start = microtime(true);

$zip = new ZipArchive();
if ($zip->open($backup_file, ZipArchive::CREATE) !== TRUE) die("❌ Não foi possível criar ZIP.\n");

// adiciona banco de dados
$zip->addFile($db_file, basename($db_file));

// Conta total de arquivos primeiro
$file_list = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wp_path));
$total_files = 0;
foreach ($file_list as $f) {
    if (!$f->isDir()) $total_files++;
}

// adiciona wp-content (ou o site inteiro)
$dir = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wp_path));
$file_count = 0;
$last_percent = 0;

foreach ($dir as $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($wp_path) + 1);
        $zip->addFile($filePath, $relativePath);

        $file_count++;
        $percent = floor(($file_count / $total_files) * 100);

        // Atualiza a cada 5%
        if ($percent >= $last_percent + 5 || $file_count == $total_files) {
            $bar = str_repeat('█', floor($percent / 2)) . str_repeat('░', 50 - floor($percent / 2));
            echo "\r   [$bar] $percent% ($file_count/$total_files arquivos)";
            $last_percent = $percent;
        }
    }
}
echo "\n";
$zip->close();

$zip_size = filesize($backup_file);
$step_time = round(microtime(true) - $step_start, 2);
echo "   ✓ Backup compactado (" . formatBytes($zip_size) . " em {$step_time}s)\n\n";

// === 3. Envia para Google Drive ===
echo "☁️  [3/5] Enviando para Google Drive...\n";
echo "   🔧 Debug: Verificando arquivo de upload...\n";
flush();

$upload_script = __DIR__ . '/google-drive-upload.php';
if (!file_exists($upload_script)) {
    die("   ❌ Erro: google-drive-upload.php não encontrado\n");
}

echo "   🔧 Debug: Carregando google-drive-upload.php...\n";
flush();

$step_start = microtime(true);

require_once $upload_script;

echo "   🔧 Debug: Arquivo carregado, chamando uploadToDrive()...\n";
flush();

uploadToDrive($backup_file, $token_path, $site_name, $year, $month, $date_drive);

$step_time = round(microtime(true) - $step_start, 2);
echo "   ✓ Upload concluído em {$step_time}s\n\n";

// === 4. Limpa arquivos temporários ===
echo "🧹 [4/5] Limpando arquivos temporários...\n";
unlink($db_file);
echo "   ✓ Arquivo SQL temporário removido\n\n";

// === 5. Limpa backups antigos (manter apenas os últimos 7) ===
echo "🗂️  [5/5] Gerenciando versões antigas...\n";
$backups = glob($backup_dir . '/*.zip');
if (count($backups) > $max_backups) {
    // Ordena por data de modificação (mais antigos primeiro)
    usort($backups, function($a, $b) {
        return filemtime($a) - filemtime($b);
    });

    // Remove os mais antigos
    $to_remove = count($backups) - $max_backups;
    for ($i = 0; $i < $to_remove; $i++) {
        unlink($backups[$i]);
        echo "   🗑️  Removido: " . basename($backups[$i]) . "\n";
    }
    echo "   ✓ Mantidas apenas as últimas 7 versões locais\n";
} else {
    echo "   ✓ Nenhuma limpeza necessária (total: " . count($backups) . " backups)\n";
}

$total_time = round(microtime(true) - $start_time, 2);
echo "\n";
echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║              ✅ BACKUP CONCLUÍDO COM SUCESSO!             ║\n";
echo "║                                                            ║\n";
echo "║  📁 Local: backup/{$date_local}.zip" . str_repeat(' ', 29 - strlen($date_local)) . "║\n";
echo "║  ☁️  Drive: {$site_name}/{$year}/{$month}/{$date_drive}.zip" . str_repeat(' ', 29 - strlen($site_name) - strlen($year) - strlen($month) - strlen($date_drive)) . "║\n";
echo "║  ⏱️  Tempo total: {$total_time}s" . str_repeat(' ', 42 - strlen($total_time)) . "║\n";
echo "╚════════════════════════════════════════════════════════════╝\n";
echo "\n";
