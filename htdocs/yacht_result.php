<?php
// リザルト：1試合の結果（順位と役ごとの点数）を表示する
require_once __DIR__ . '/yacht_lib.php';
yacht_ensure_table();
$db = yacht_db();

$id   = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare('SELECT * FROM yacht_results WHERE id = :id');
$stmt->execute([':id' => $id]);
$result = $stmt->fetch();

$players = [];
if ($result) {
    $stmt = $db->prepare('SELECT * FROM yacht_result_players WHERE result_id = :id ORDER BY place, seat');
    $stmt->execute([':id' => $id]);
    $players = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>リザルト | ヨット</title>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;900&family=Shippori+Mincho+B1:wght@600;800&family=Zen+Kaku+Gothic+New:wght@500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="yacht_base.css">
</head>
<body>
<div class="wrap">
  <header class="brand">
    <div class="logo"><div><h1>RESULT</h1><p>対戦の結果</p></div></div>
    <a class="help" href="yacht_ranking.php">🏆 ランキング</a>
    <a class="help" href="yacht.php">ゲームへ戻る</a>
  </header>
  <div class="rope" aria-hidden="true"></div>

<?php if (!$result): ?>
  <p class="error">この結果は見つかりませんでした</p>
<?php else: ?>
  <section class="card">
    <h2>順位</h2>
    <p class="switch"><?= h(date('Y/n/j H:i', strtotime($result['finished_at']))) ?> ／ <?= (int)$result['player_count'] ?>人 ／ 部屋 <?= h($result['room_code']) ?></p>
    <div class="scroll"><table class="data">
      <tr><th>順位</th><th>名前</th><th class="num">上段</th><th class="num">ボーナス</th><th class="num">合計</th></tr>
<?php foreach ($players as $p): ?>
      <tr>
        <td><span class="rank r<?= (int)$p['place'] ?>"><?= (int)$p['place'] ?></span><?= $p['place'] == 1 ? ' 🏆' : '' ?></td>
        <td><?= h($p['name']) ?><?= $p['is_npc'] ? '<span class="tag">NPC</span>' : '' ?></td>
        <td class="num"><?= (int)$p['upper_total'] ?></td>
        <td class="num"><?= (int)$p['bonus'] ?></td>
        <td class="num"><b><?= (int)$p['total'] ?></b></td>
      </tr>
<?php endforeach; ?>
    </table></div>
  </section>

  <section class="card">
    <h2>点数表</h2>
    <div class="scroll"><table class="data">
      <tr><th>役</th><?php foreach ($players as $p): ?><th class="num"><?= h($p['name']) ?></th><?php endforeach; ?></tr>
<?php foreach (YACHT_CATEGORIES as $cat => [$label]): ?>
      <tr>
        <td><?= h($label) ?></td>
<?php foreach ($players as $p): ?>
        <td class="num<?= (int)$p[$cat] === 0 ? ' muted' : '' ?>"><?= (int)$p[$cat] ?></td>
<?php endforeach; ?>
      </tr>
<?php if ($cat === 'sixes'): ?>
      <tr class="sub"><td>上段の合計（<?= YACHT_BONUS_LINE ?>点以上で+<?= YACHT_BONUS ?>）</td><?php foreach ($players as $p): ?><td class="num"><?= (int)$p['upper_total'] ?><?= $p['bonus'] ? ' +' . (int)$p['bonus'] : '' ?></td><?php endforeach; ?></tr>
<?php endif; ?>
<?php endforeach; ?>
      <tr class="total"><td>合計</td><?php foreach ($players as $p): ?><td class="num"><?= (int)$p['total'] ?></td><?php endforeach; ?></tr>
    </table></div>
  </section>
<?php endif; ?>
</div>
</body>
</html>
