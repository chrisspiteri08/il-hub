<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/db_config.php';

$seriesStmt = $pdo->prepare('SELECT id FROM series WHERE slug = ? LIMIT 1');
$seriesStmt->execute(['cool-bro']);
$seriesId = (int) $seriesStmt->fetchColumn();
if ($seriesId < 1) {
    throw new RuntimeException('Series with slug cool-bro is missing.');
}

$tagStmt = $pdo->prepare('SELECT id, name FROM tags WHERE LOWER(name) IN (?, ?)');
$tagStmt->execute(['comedy', 'lifestyle']);
$tagIds = [];
foreach ($tagStmt as $tag) {
    $tagIds[strtolower((string) $tag['name'])] = (int) $tag['id'];
}
if (empty($tagIds['comedy']) || empty($tagIds['lifestyle'])) {
    throw new RuntimeException('Required comedy or lifestyle tag is missing.');
}

$description = "Stejjer mill-Bibbja, mirrakkonta b'mod sempliċi u modern (Newsbook / RTK103).";

$pdo->beginTransaction();
try {
    $jobsStmt = $pdo->prepare('SELECT id FROM automated_imports WHERE series_id = ?');
    $jobsStmt->execute([$seriesId]);
    $jobIds = array_map('intval', $jobsStmt->fetchAll(PDO::FETCH_COLUMN));

    $deleteImportTag = $pdo->prepare('DELETE FROM import_tags WHERE import_id = ? AND tag_id = ?');
    $addImportTag = $pdo->prepare('INSERT IGNORE INTO import_tags (import_id, tag_id) VALUES (?, ?)');
    foreach ($jobIds as $jobId) {
        $deleteImportTag->execute([$jobId, $tagIds['comedy']]);
        $addImportTag->execute([$jobId, $tagIds['lifestyle']]);
    }

    $deleteEpisodeTags = $pdo->prepare(
        'DELETE et FROM episode_tags et JOIN episodes e ON e.id = et.episode_id WHERE e.series_id = ? AND et.tag_id = ?'
    );
    $deleteEpisodeTags->execute([$seriesId, $tagIds['comedy']]);

    $addEpisodeTags = $pdo->prepare(
        'INSERT IGNORE INTO episode_tags (episode_id, tag_id) SELECT id, ? FROM episodes WHERE series_id = ?'
    );
    $addEpisodeTags->execute([$tagIds['lifestyle'], $seriesId]);

    $updateSeries = $pdo->prepare('UPDATE series SET description = ? WHERE id = ?');
    $updateSeries->execute([$description, $seriesId]);

    $pdo->commit();
    echo 'series_id=' . $seriesId . PHP_EOL;
    echo 'jobs=' . count($jobIds) . PHP_EOL;
    echo 'status=ok' . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
