<?php
declare(strict_types=1);

require_once __DIR__ . '/portfolio-store.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

$projects = portfolio_read_json(portfolio_data_file('projects.php'));
$publicProjects = array_map(static function (array $project): array {
    return [
        'id' => (string) ($project['id'] ?? ''),
        'name' => (string) ($project['name'] ?? ''),
        'category' => (string) ($project['category'] ?? ''),
        'description' => (string) ($project['description'] ?? ''),
        'tags' => is_array($project['tags'] ?? null) ? $project['tags'] : [],
        'url' => (string) ($project['url'] ?? ''),
        'image' => (string) ($project['image'] ?? ''),
    ];
}, array_values(array_filter($projects, 'is_array')));

echo json_encode($publicProjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);