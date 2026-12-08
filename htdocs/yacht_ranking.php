<?php
// ランキング：終わった対戦の記録（yacht_results / yacht_result_players）を集計して表示する
require_once __DIR__ . '/yacht_lib.php';
yacht_ensure_table();
$db = yacht_db();

// ?npc=1 で NPC の記録もハイスコアに入れる
$withNpc = ($_GET['npc'] ?? '') === '1';

// ハイスコア TOP10（1試合の点数が高い順）
$high = $db->query('SELECT p.name, p.is_npc, p.total, p.place, r.id, r.player_count, r.finished_at
    FROM yacht_result_players p JOIN yacht_results r ON r.id = p.result_id
    ' . ($withNpc ? '' : 'WHERE p.is_npc = 0') . '
    ORDER BY p.total DESC, r.finished_at ASC LIMIT 10')->fetchAll();

// プレイヤーごとの成績（同じ名前は同じ人として数える。NPC は除く）
$stats = $db->query('SELECT name, COUNT(*) AS games, SUM(place = 1) AS wins, MAX(total) AS best, ROUND(AVG(total)) AS avg
    FROM yacht_result_players WHERE is_npc = 0
    GROUP BY name ORDER BY wins DESC, best DESC LIMIT 20')->fetchAll();

// 最近の対戦
$recent = $db->query("SELECT r.id, r.player_count, r.finished_at,
        GROUP_CONCAT(CASE WHEN p.place = 1 THEN p.name END SEPARATOR '・') AS winners, MAX(p.total) AS top
    FROM yacht_results r JOIN yacht_result_players p ON p.result_id = r.id
    GROUP BY r.id ORDER BY r.id DESC LIMIT 10")->fetchAll();

// 同点は同じ順位にする
function ranks(array $rows, string $key): array
{
    $list = [];
    foreach ($rows as $i => $row) {
        $list[] = ($i > 0 && $row[$key] === $rows[$i - 1][$key]) ? end($list) : $i + 1;
    }
    return $list;
}
$highRanks = ranks($high, 'total');
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ランキング | ヨット</title>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;900&family=Shippori+Mincho+B1:wght@600;800&family=Zen+Kaku+Gothic+New:wght@500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="yacht_base.css">
</head>
<body>
<div class="wrap">
  <header class="brand">
    <div class="logo"><div><h1>RANKING</h1><p>ヨットの成績</p></div></div>
    <a class="help" href="yacht.php">← ゲームへ戻る</a>
  </header>
  <div class="rope" aria-hidden="true"></div>

  <div class="grid2">
    <section class="card">
      <h2>ハイスコア TOP10</h2>
      <p class="switch"><?= $withNpc ? 'NPC を含む ／ <a href="?">人だけにする</a>' : '人だけ ／ <a href="?npc=1">NPC も含める</a>' ?></p>
<?php if (!$high): ?>
      <p class="muted">まだ記録がありません。1試合終わるとここに載ります。</p>
<?php else: ?>
      <div class="scroll"><table class="data">
        <tr><th>順位</th><th>名前</th><th class="num">点数</th><th>その試合</th><th>日時</th></tr>
<?php foreach ($high as $i => $row): $rank = $highRanks[$i]; ?>
        <tr>
          <td><span class="rank r<?= $rank ?>"><?= $rank ?></span></td>
          <td><?= h($row['name']) ?><?= $row['is_npc'] ? '<span class="tag">NPC</span>' : '' ?></td>
          <td class="num"><b><?= (int)$row['total'] ?></b></td>
          <td><a href="yacht_result.php?id=<?= (int)$row['id'] ?>"><?= (int)$row['player_count'] ?>人中 <?= (int)$row['place'] ?>位</a></td>
          <td class="muted"><?= h(date('n/j H:i', strtotime($row['finished_at']))) ?></td>
        </tr>
<?php endforeach; ?>
      </table></div>
<?php endif; ?>
    </section>

    <section class="card">
      <h2>プレイヤー成績</h2>
      <p class="switch">勝ち数の多い順（NPC は除く）</p>
<?php if (!$stats): ?>
      <p class="muted">まだ記録がありません。</p>
<?php else: ?>
      <div class="scroll"><table class="data">
        <tr><th>名前</th><th class="num">試合</th><th class="num">1位</th><th class="num">勝率</th><th class="num">最高</th><th class="num">平均</th></tr>
<?php foreach ($stats as $row): ?>
        <tr>
          <td><?= h($row['name']) ?></td>
          <td class="num"><?= (int)$row['games'] ?></td>
          <td class="num"><b><?= (int)$row['wins'] ?></b></td>
          <td class="num"><?= round($row['wins'] / $row['games'] * 100) ?>%</td>
          <td class="num"><?= (int)$row['best'] ?></td>
          <td class="num"><?= (int)$row['avg'] ?></td>
        </tr>
<?php endforeach; ?>
      </table></div>
<?php endif; ?>
    </section>
  </div>

  <section class="card">
    <h2>最近の対戦</h2>
<?php if (!$recent): ?>
    <p class="muted">まだ記録がありません。</p>
<?php else: ?>
    <div class="scroll"><table class="data">
      <tr><th>日時</th><th>人数</th><th>勝者</th><th class="num">勝者の点</th><th></th></tr>
<?php foreach ($recent as $row): ?>
      <tr>
        <td class="muted"><?= h(date('n/j H:i', strtotime($row['finished_at']))) ?></td>
        <td><?= (int)$row['player_count'] ?>人</td>
        <td>🏆 <?= h($row['winners']) ?></td>
        <td class="num"><?= (int)$row['top'] ?></td>
        <td><a href="yacht_result.php?id=<?= (int)$row['id'] ?>">リザルト →</a></td>
      </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
  </section>
</div>
</body>
</html>
