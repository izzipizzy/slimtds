<?php
// Local visual preview only. No database, sessions or production settings writes.
declare(strict_types=1);

require dirname(__DIR__) . '/src/Plugin/Plugin.php';
require dirname(__DIR__) . '/src/Plugin/ConversionPlugin.php';

$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
if (($argv[1] ?? '') === '--validate') {
    try {
        echo json_encode((new App\Plugin\ConversionPlugin())->configuration(json_encode($input, JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage());
        exit(1);
    }
    exit;
}
function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path): string { return $path; }
function csrf_field(string $token): string { return '<input type="hidden" name="_preview" value="1">'; }
function t(string $key): string {
    static $translations;
    if ($translations === null) {
        $translations = [];
        $source = file_get_contents(dirname(__DIR__) . '/resources/translations/messages.ru.yaml');
        $block = substr($source, strrpos($source, "\nplugins:"));
        preg_match_all('/^  ([a-z_]+): (.+)$/m', $block, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) $translations['plugins.' . $match[1]] = str_starts_with($match[2], '"') ? json_decode($match[2], true) : $match[2];
    }
    return $translations[$key] ?? $key;
}
$values = ['plugin_conversion_enabled' => $input['enabled'] ? '1' : '0', 'plugin_conversion_config' => json_encode($input['config'], JSON_THROW_ON_ERROR)];
$errors = isset($input['error']) ? ['plugins' => $input['error']] : [];
$plugin_draft = null;
$csrf_token = '';
require dirname(__DIR__) . '/resources/views/admin/settings/_plugins_tab.php';
