<?php
// ヨット：リンクを知っている人と遊べるサイコロ対戦（2〜4人）
// yacht.php              … 部屋を作る／コードで入る
// yacht.php?room=ABCDEF  … 対戦画面（このURLを相手に送る）
require_once __DIR__ . '/yacht_lib.php';

$error = '';
$defaultName = $_SESSION['yacht_name'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $name = yacht_clean_name((string)($_POST['name'] ?? ''));
    if ($name === '') {
        $error = '名前を入れてください';
    } else {
        $_SESSION['yacht_name'] = $name;
        redirect('yacht.php?room=' . yacht_create_room($name));
    }
}
// 開発者モード：?dev=1 で ON、?dev=0 で OFF（このブラウザだけ）
if (isset($_GET['dev'])) {
    $_SESSION['yacht_dev'] = $_GET['dev'] === '1';
}
if (isset($_GET['code'])) {
    $code = strtoupper(trim((string)$_GET['code']));
    if (yacht_valid_code($code)) {
        redirect('yacht.php?room=' . $code);
    }
    $error = '部屋コードは6文字の英数字です';
}

// ルール欄の例に使う小さいサイコロ。マイナスの目は点に数えないサイコロとして薄く表示する
function mini_dice(array $dice): string
{
    $pips = [1 => [4], 2 => [0, 8], 3 => [0, 4, 8], 4 => [0, 2, 6, 8], 5 => [0, 2, 4, 6, 8], 6 => [0, 2, 3, 5, 6, 8]];
    $html = '';
    foreach ($dice as $d) {
        $face  = abs($d);
        $cells = '';
        for ($k = 0; $k < 9; $k++) {
            $cells .= in_array($k, $pips[$face], true) ? '<span></span>' : '<b></b>';
        }
        $html .= '<i class="mini f' . $face . ($d < 0 ? ' dim' : '') . '">' . $cells . '</i>';
    }
    return $html;
}

// ルール欄の役の例：[役, つくり方, 出目の例, 点]
const YACHT_EXAMPLES = [
    ['1の目〜6の目', 'その目の数だけを合計（例は「3の目」）', [3, 3, 3, -5, -6], '9点'],
    ['チョイス',     '5つの目をぜんぶ合計（条件なし）',     [6, 5, 4, 4, 2], '21点'],
    ['フォーダイス', '同じ目が4つ以上 → 5つの合計',         [5, 5, 5, 5, 2], '22点'],
    ['フルハウス',   '同じ目3つ＋同じ目2つ → 5つの合計',    [3, 3, 3, 6, 6], '21点'],
    ['S.ストレート', '4つ連続した目（1234・2345・3456）',   [1, 2, 3, 4, -6], '15点'],
    ['B.ストレート', '5つ連続した目（12345・23456）',       [2, 3, 4, 5, 6], '30点'],
    ['ヨット',       '5つぜんぶ同じ目',                     [4, 4, 4, 4, 4], '50点'],
];

$room = strtoupper((string)($_GET['room'] ?? ''));
if ($room !== '') {
    yacht_ensure_table();
    if (!yacht_valid_code($room) || yacht_load($room) === null) {
        $error = '部屋 ' . $room . ' は見つかりませんでした';
        $room  = '';
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ヨット<?= $room !== '' ? ' #' . h($room) : '' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;900&family=Shippori+Mincho+B1:wght@600;800&family=Zen+Kaku+Gothic+New:wght@500;700&display=swap" rel="stylesheet">
<style>
/* 夜の港：紺の海・真鍮の金具・チーク材のトレイ・象牙色のサイコロと航海日誌 */
:root {
  --sea-0: #071a2e; --sea-1: #0c2a47; --sea-2: #164068; --foam: #dfe9f0;
  --brass: #c9a24a; --brass-hi: #f0d68c; --brass-lo: #8a6a24;
  --ivory: #fbf6ea; --ivory-2: #f2ead7; --ink: #15263b; --muted: #6c7a8b; --line: #d8ccb2;
  --teak-hi: #9a5f34; --teak-lo: #5a3218; --felt: #0f4a4c; --felt-lo: #08302f;
  --red: #c8413a; --teal: #1f8a78;
  --p0: #c8413a; --p1: #2f6fb5; --p2: #e0b23a; --p3: #2e8b6e;   /* 信号旗の色 */
  --serif: "Shippori Mincho B1", "Yu Mincho", serif;
  --sans: "Zen Kaku Gothic New", system-ui, sans-serif;
}
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; color: var(--foam); font: 500 15px/1.6 var(--sans);
  background:
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='24' viewBox='0 0 160 24'%3E%3Cpath d='M0 12 Q20 2 40 12 T80 12 T120 12 T160 12' fill='none' stroke='%23ffffff' stroke-opacity='.035' stroke-width='2'/%3E%3C/svg%3E") 0 0 / 160px 24px,
    radial-gradient(120% 60% at 50% 0%, var(--sea-2) 0%, transparent 70%),
    linear-gradient(180deg, var(--sea-1) 0%, var(--sea-0) 100%);
  background-attachment: fixed; background-color: var(--sea-0); }
.wrap { max-width: 1180px; margin: 0 auto; padding: 12px 16px 16px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }

/* タイトル */
.brand { display: flex; align-items: center; gap: 12px 16px; flex-wrap: wrap; }
.brand .logo { display: flex; align-items: center; gap: 10px; }
.brand svg { flex: none; filter: drop-shadow(0 4px 10px rgba(0,0,0,.4)); }
h1 { margin: 0; font: 900 30px/1 "Cinzel", var(--serif); letter-spacing: .14em;
  background: linear-gradient(180deg, var(--brass-hi), var(--brass) 55%, var(--brass-lo)); -webkit-background-clip: text; background-clip: text; color: transparent; }
.brand p { margin: 3px 0 0; font: 600 11px var(--serif); color: #a9bccd; letter-spacing: .2em; }
.rope { height: 4px; border-radius: 2px; opacity: .6;
  background: repeating-linear-gradient(-45deg, var(--brass) 0 5px, var(--brass-lo) 5px 10px); }

/* 紙のパネル（航海日誌） */
.card { background: linear-gradient(180deg, var(--ivory), var(--ivory-2)); color: var(--ink); border-radius: 14px; padding: 16px 18px;
  box-shadow: 0 1px 0 rgba(255,255,255,.6) inset, 0 10px 30px rgba(0,0,0,.35); border: 1px solid #e4d8bd; }
.card h2 { margin: 0 0 8px; font: 800 19px var(--serif); color: var(--ink); display: flex; align-items: center; gap: 10px; }
.card h2::before { content: ""; width: 8px; height: 8px; border: 2px solid var(--brass); transform: rotate(45deg); }
.muted { color: var(--muted); }

.btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid var(--brass-lo); border-radius: 999px;
  background: linear-gradient(180deg, var(--brass-hi), var(--brass) 60%, #b08a35); color: #2a1d05;
  font: 700 15px var(--sans); padding: 10px 22px; cursor: pointer; text-decoration: none; letter-spacing: .05em;
  box-shadow: 0 1px 0 rgba(255,255,255,.6) inset, 0 4px 0 var(--brass-lo), 0 8px 16px rgba(0,0,0,.3); transition: transform .08s, box-shadow .08s; }
.btn:hover:not(:disabled) { filter: brightness(1.06); }
.btn:active:not(:disabled) { transform: translateY(3px); box-shadow: 0 1px 0 rgba(255,255,255,.6) inset, 0 1px 0 var(--brass-lo), 0 3px 8px rgba(0,0,0,.3); }
.btn:disabled { background: #cfc6b2; color: #7d7563; border-color: #b5ab95; box-shadow: none; cursor: default; }
.btn.ghost { background: transparent; color: var(--ink); border: 1.5px solid var(--ink); box-shadow: none; }
.btn.ghost:hover { background: rgba(21,38,59,.06); }
.btn.big { font-size: 18px; padding: 13px 34px; }
input[type=text] { font: 700 16px var(--sans); border: 1.5px solid #cbbd9c; border-radius: 10px; padding: 10px 12px; background: #fffdf7; color: var(--ink); min-width: 0; }
input[type=text]:focus { outline: 2px solid var(--brass); outline-offset: 1px; border-color: var(--brass); }
.lobby { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; align-items: start; }
.row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
.row input[type=text] { flex: 1 1 160px; }
.error { background: #fbe3df; color: #7a1d16; border-left: 4px solid var(--red); border-radius: 8px; padding: 10px 14px; font-weight: 700; margin: 0; }
.toast { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 10; max-width: calc(100% - 32px); box-shadow: 0 8px 24px rgba(0,0,0,.4); }

/* 招待リンク */
.share { flex: 1 1 380px; display: flex; align-items: center; gap: 8px; min-width: 0; background: rgba(7,26,46,.55);
  border: 1px solid rgba(201,162,74,.45); border-radius: 999px; padding: 4px 4px 4px 14px; }
.share b { font: 800 13px var(--serif); color: var(--brass-hi); letter-spacing: .08em; white-space: nowrap; }
.share input[type=text] { flex: 1; min-width: 0; font-size: 12px; padding: 5px 10px; border-radius: 999px; background: rgba(255,255,255,.08); color: var(--foam); border-color: rgba(255,255,255,.15); }
.share .btn, .rules-head .btn { padding: 6px 14px; font-size: 13px; box-shadow: none; color: var(--brass-hi); border-color: var(--brass); white-space: nowrap; }
.share .btn:hover, .rules-head .btn:hover { background: rgba(201,162,74,.14); }
.warn { margin: -4px 0 0; font-size: 12px; color: #f6e2a8; }
.warn code { background: rgba(255,255,255,.1); padding: 1px 5px; border-radius: 4px; }

/* プレイヤー */
.game { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; align-items: start; }
.game.has-sheet { grid-template-columns: minmax(0, 1fr) minmax(330px, 440px); }
.game .main { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
.tabs { display: none; }
@media (max-width: 860px) {
  .game.has-sheet { grid-template-columns: minmax(0, 1fr); gap: 10px; }
  .tabs { display: flex; gap: 4px; padding: 4px; border-radius: 999px; background: rgba(7,26,46,.6); border: 1px solid rgba(201,162,74,.4); }
  .tabs button { flex: 1; border: 0; border-radius: 999px; padding: 7px; font: 700 14px var(--sans); color: #a9bccd; background: transparent; cursor: pointer; }
  .tabs button.on { background: var(--brass); color: #2a1d05; }
  .tabs .badge { display: inline-block; margin-left: 6px; padding: 0 7px; border-radius: 99px; background: var(--teal); color: #fff; font-size: 11px; }
  .game[data-view=dice] .side { display: none; }
  .game[data-view=sheet] .main { display: none; }   /* 合計点は点数表にもある */
}
@media (max-width: 560px) {
  .share input[type=text] { display: none; }
  .share { flex-basis: 100%; justify-content: space-between; }
  .players { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; }
  .pl { padding: 4px 10px 4px 14px; }
  .pl .n { font-size: 13px; }
  .pl .t { font-size: 18px; }
  .pl.now::after { top: 5px; }
  .brand .logo { flex: 1; }
  .share { order: 3; padding-left: 12px; }
  .warn { font-size: 11px; }
  .log li:not(:last-child) { display: none; }   /* スマホは最新の1行だけ */
  .logbox { padding: 6px 12px; }
}
.players { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
.pl { position: relative; border-radius: 12px; padding: 6px 12px 6px 16px; overflow: hidden;
  background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.12); }
.pl::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 6px; background: var(--c); }
.pl .n { font-weight: 700; display: flex; gap: 6px; align-items: center; overflow: hidden; white-space: nowrap; color: #fff; padding-right: 40px; }
.pl .t { font: 700 24px/1.1 "Cinzel", var(--serif); color: var(--brass-hi); }
.pl .t small { font: 500 12px var(--sans); color: #a9bccd; margin-left: 2px; }
.pl.now { border-color: var(--brass); background: rgba(201,162,74,.14); box-shadow: 0 0 0 1px var(--brass), 0 0 24px rgba(240,214,140,.25); }
.pl.now::after { content: "手番"; position: absolute; top: 8px; right: 10px; background: var(--brass); color: #2a1d05; font-size: 11px; font-weight: 700; padding: 1px 9px; border-radius: 99px; }
.tag { font-size: 10px; font-weight: 700; color: #a9bccd; border: 1px solid rgba(169,188,205,.5); border-radius: 99px; padding: 0 6px; letter-spacing: .05em; }

/* サイコロのトレイ（チーク材の枠＋フェルト） */
.board { display: grid; gap: 10px; justify-items: center; text-align: center; color: var(--foam); border-radius: 22px; padding: 16px 18px 18px;
  background: radial-gradient(120% 90% at 50% 30%, #156063 0%, var(--felt) 45%, var(--felt-lo) 100%);
  box-shadow: inset 0 6px 24px rgba(0,0,0,.55), 0 0 0 8px var(--teak-lo), 0 0 0 9px #3a1f0e, 0 0 0 10px var(--teak-hi), 0 18px 34px rgba(0,0,0,.5);
  margin: 10px; }
.turn-msg { margin: 0; font: 800 18px var(--serif); letter-spacing: .05em; color: #fff; }
.turn-msg .round { display: block; font: 700 12px "Cinzel", var(--serif); color: var(--brass-hi); letter-spacing: .3em; margin-bottom: 2px; }
.board .muted { color: #9cc2c0; }
.dice { display: flex; gap: 14px; flex-wrap: wrap; justify-content: center; padding: 6px 0 18px; }
.die { width: 68px; height: 68px; border: 0; border-radius: 16px; padding: 10px; position: relative; cursor: default;
  display: grid; grid-template: repeat(3, 1fr) / repeat(3, 1fr);
  background: radial-gradient(90% 90% at 30% 25%, #fffef9 0%, #f4ecd8 60%, #e2d5b5 100%);
  box-shadow: inset -3px -4px 6px rgba(120,95,50,.35), inset 2px 2px 3px rgba(255,255,255,.9), 0 6px 0 #b9a87f, 0 10px 14px rgba(0,0,0,.45);
  transition: transform .15s ease, box-shadow .15s ease; }
.die.blank { background: rgba(255,255,255,.06); box-shadow: inset 0 0 0 2px rgba(255,255,255,.16); }
.die span { width: 12px; height: 12px; border-radius: 50%; place-self: center;
  background: radial-gradient(circle at 35% 35%, #33506f, var(--ink) 70%); box-shadow: inset 0 1px 1px rgba(0,0,0,.5); }
.die.f1 span { width: 17px; height: 17px; background: radial-gradient(circle at 35% 35%, #e46b62, var(--red) 70%); }
.die.can { cursor: pointer; }
.die.can:hover { transform: translateY(-3px); }
.die.held { transform: translateY(-8px); box-shadow: inset -3px -4px 6px rgba(120,95,50,.35), inset 2px 2px 3px rgba(255,255,255,.9),
  0 0 0 3px var(--brass-hi), 0 0 18px rgba(240,214,140,.6), 0 14px 16px rgba(0,0,0,.45); }
.die.held::after { content: "KEEP"; position: absolute; left: 50%; bottom: -30px; transform: translateX(-50%); font: 700 10px "Cinzel", serif; letter-spacing: .2em;
  background: var(--brass); color: #2a1d05; border-radius: 4px; padding: 1px 6px; }
.die.roll { animation: roll .55s cubic-bezier(.2,.8,.3,1.2); }
@keyframes roll { 0% { transform: translateY(-30px) rotate(-200deg) scale(.6); opacity: .3; } 70% { transform: translateY(2px) rotate(10deg) scale(1.04); opacity: 1; } 100% { transform: none; } }
.rolls-left { display: flex; gap: 8px; justify-content: center; align-items: center; font: 700 11px "Cinzel", serif; color: #9cc2c0; letter-spacing: .2em; }
.rolls-left i { width: 12px; height: 12px; border-radius: 50%; border: 1.5px solid var(--brass); }
.rolls-left i.on { background: radial-gradient(circle at 35% 35%, var(--brass-hi), var(--brass)); box-shadow: 0 0 8px rgba(240,214,140,.6); }

/* 点数表（スコアカード） */
.sheet-wrap { overflow-x: auto; padding: 0; }
table.sheet { border-collapse: collapse; width: 100%; font-size: 13px; table-layout: fixed; }   /* 名前が長くても列幅は均等 */
.sheet col.c0 { width: 112px; }
.sheet th, .sheet td { border-bottom: 1px solid var(--line); padding: 4px 6px; text-align: center; height: 29px; }
.sheet th:first-child, .sheet td:first-child { text-align: left; padding-left: 14px; }
.sheet thead th { background: var(--ink); color: var(--ivory); font: 700 13px var(--sans); white-space: nowrap; max-width: 120px; overflow: hidden; text-overflow: ellipsis;
  border-bottom: 3px solid var(--brass); padding-top: 8px; padding-bottom: 8px; }
.sheet thead th:first-child { font: 700 12px "Cinzel", serif; letter-spacing: .25em; color: var(--brass-hi); }
.sheet thead th .dot { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 5px; vertical-align: 1px; }
.sheet .cat { font: 800 13px var(--serif); cursor: help; white-space: nowrap; }
.sheet td { font-weight: 700; font-variant-numeric: tabular-nums; }
.sheet tr.sum td { background: var(--ivory-2); font-size: 12px; color: #4a5668; height: 25px; }
.sheet tr.sum + tr:not(.sum) td { border-top: 2px solid var(--ink); }
.sheet tr.total td { font: 900 18px "Cinzel", var(--serif); border-top: 3px double var(--ink); border-bottom: 0; padding: 6px; }
.sheet tr.total td:first-child { font: 800 14px var(--serif); padding-left: 14px; }
.sheet td.mine { background: rgba(201,162,74,.10); }
.pick { border: 1.5px dashed #b9ab8b; border-radius: 8px; background: transparent; font: 700 13px var(--sans); padding: 1px 10px;
  cursor: pointer; color: #9a8f78; min-width: 46px; transition: all .1s; }
.pick.good { border: 1.5px solid var(--teal); background: var(--teal); color: #fff; box-shadow: 0 2px 0 #145c50; }
.pick:hover { border-style: solid; border-color: var(--brass-lo); background: var(--brass-hi); color: #2a1d05; }

.logbox { padding: 10px 14px; }
.log { margin: 0; padding-left: 20px; font-size: 12px; line-height: 1.55; color: #4a5668; }
.log li::marker { color: var(--brass); }
.log li:last-child { font-weight: 700; color: var(--ink); }
.result { text-align: center; background: linear-gradient(180deg, #fff7dc, #f3dfa2); border-color: var(--brass); }
.result { padding: 12px 16px; }
.result .big { font: 800 24px/1.3 var(--serif); }
dialog.rules { width: min(1040px, calc(100% - 24px)); max-height: calc(100vh - 24px); padding: 0; font-size: 13px; color: #c9d6e2;
  background: linear-gradient(180deg, #0f2c47, #0a1f33); border: 1px solid rgba(201,162,74,.55); border-radius: 16px; box-shadow: 0 30px 80px rgba(0,0,0,.6); }
dialog.rules::backdrop { background: rgba(3,10,20,.72); }
.rules-head { position: sticky; top: 0; z-index: 1; display: flex; justify-content: space-between; align-items: center; gap: 12px;
  padding: 10px 18px; background: #0f2c47; border-bottom: 1px solid rgba(201,162,74,.3); }
.rules-head b { font: 800 16px var(--serif); color: var(--brass-hi); letter-spacing: .1em; }
.rules-body { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: 0 26px; padding: 0 18px 16px; }
@media (max-width: 760px) { .rules-body { grid-template-columns: minmax(0, 1fr); } }
.rules b { color: #fff; }
.rules em { font: 700 11px "Cinzel", serif; font-style: normal; letter-spacing: .15em; background: var(--brass); color: #2a1d05; border-radius: 4px; padding: 0 5px; }
.rules h3 { margin: 14px 0 6px; font: 800 15px var(--serif); color: var(--brass-hi); display: flex; align-items: center; gap: 8px; }
.rules h3::after { content: ""; flex: 1; height: 1px; background: rgba(201,162,74,.35); }
.rules .goal { margin: 0; }
.steps { list-style: none; counter-reset: step; margin: 0; padding: 0; display: grid; gap: 6px; }
.steps li { counter-increment: step; position: relative; padding: 6px 10px 6px 44px; background: rgba(255,255,255,.05); border-radius: 10px; }
.steps li::before { content: counter(step); position: absolute; left: 10px; top: 7px; width: 26px; height: 26px; border-radius: 50%;
  background: var(--brass); color: #2a1d05; font: 900 14px/26px "Cinzel", serif; text-align: center; }
.steps b { display: block; }
.steps span { color: #a9bccd; font-size: 12px; }
.note { margin: 8px 0 0; padding: 6px 10px; border-radius: 10px; background: rgba(240,214,140,.12); color: #f6e2a8; font-size: 13px; }
.ex-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 6px; }
.ex { background: rgba(255,255,255,.05); border-radius: 10px; padding: 6px 10px; }
.ex-name { font: 800 15px var(--serif); color: #fff; }
.ex-how { font-size: 11px; color: #a9bccd; margin-bottom: 4px; }
.ex-dice { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
.ex-pt { margin-left: 6px; font-weight: 700; color: var(--brass-hi); white-space: nowrap; }
.mini { width: 26px; height: 26px; border-radius: 6px; padding: 4px; display: inline-grid; grid-template: repeat(3, 1fr) / repeat(3, 1fr);
  background: linear-gradient(145deg, #fffef9, #e8dcc0); box-shadow: 0 2px 0 #b9a87f; }
.mini.dim { opacity: .35; }
.mini span { width: 5px; height: 5px; border-radius: 50%; background: var(--ink); place-self: center; }
.mini.f1 span { width: 7px; height: 7px; background: var(--red); }
.tips { margin: 0; padding-left: 20px; display: grid; gap: 4px; }
.tips li::marker { color: var(--brass); }
.help { margin-left: auto; align-self: center; background: transparent; cursor: pointer; font-family: var(--sans); color: var(--brass-hi); border: 1px solid var(--brass); border-radius: 999px; padding: 4px 12px; font-size: 13px; font-weight: 700; text-decoration: none; white-space: nowrap; }
.help:hover { background: rgba(201,162,74,.12); }

/* 開発者モードのパネル */
.dev { padding: 10px 12px;
  background: rgba(10,14,22,.94); color: #d6f5e3; border: 1px solid #3ddc84; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,.5);
  font: 500 12px/1.5 ui-monospace, Consolas, monospace; display: grid; grid-template-columns: 1fr 1fr; gap: 6px 14px; }
.dev-head, .dev-hint { grid-column: 1 / -1; }
@media (max-width: 560px) { .dev { grid-template-columns: 1fr; } }
.dev-head { display: flex; justify-content: space-between; align-items: center; }
.dev-head b { color: #3ddc84; letter-spacing: .15em; }
.dev-hint { margin: 0; color: #7fa891; font-size: 11px; }
.dev-sec { display: grid; gap: 5px; align-content: start; border-top: 1px dashed #2c4a3a; padding-top: 7px; }
.dev-sec > span { color: #3ddc84; font-weight: 700; }
.dev-sec small { color: #7fa891; font-size: 11px; }
.dev-dice { display: flex; gap: 4px; }
.dev-dice select { flex: 1; min-width: 0; font: 700 13px ui-monospace, Consolas, monospace; background: #142019; color: #fff; border: 1px solid #2c4a3a; border-radius: 5px; padding: 3px; }
.dev-presets { display: flex; flex-wrap: wrap; gap: 4px; }
.dev-chip { font: 700 11px ui-monospace, Consolas, monospace; background: transparent; color: #3ddc84; border: 1px solid #3ddc84; border-radius: 99px; padding: 1px 8px; cursor: pointer; }
.dev-chip:hover { background: rgba(61,220,132,.15); }
.dev-btn { font: 700 12px ui-monospace, Consolas, monospace; background: #3ddc84; color: #0a0e16; border: 0; border-radius: 6px; padding: 6px; cursor: pointer; }
.dev-btn:disabled { background: #2c3a33; color: #6b7d73; cursor: default; }
@media (max-width: 480px) {
  h1 { font-size: 26px; }
  .brand p { display: none; }
  .die { width: 52px; height: 52px; border-radius: 12px; padding: 7px; }
  .die span { width: 9px; height: 9px; }
  .die.f1 span { width: 13px; height: 13px; }
  .dice { gap: 8px; }
  .board { padding: 16px 10px 20px; }
  .sheet th, .sheet td { padding: 6px 4px; }
}
@media (max-width: 860px) {
  .sheet th, .sheet td { height: 25px; padding-top: 2px; padding-bottom: 2px; }
  .pick { line-height: 1.3; }
  .dev-hint, .dev-sec small { display: none; }   /* スマホでは説明を省いて1画面に収める */
  .sheet col.c0 { width: 96px; }
  .sheet thead th { font-size: 11px; padding-left: 3px; padding-right: 3px; }
  .sheet thead th .dot { display: block; margin: 0 auto 2px; }
}
</style>
</head>
<body>
<div class="wrap">
  <header class="brand">
    <div class="logo">
      <svg width="40" height="40" viewBox="0 0 64 64" aria-hidden="true">
        <circle cx="32" cy="32" r="31" fill="#0c2a47" stroke="#c9a24a" stroke-width="2"/>
        <path d="M33 10 L33 42 L50 42 Z" fill="#fbf6ea"/>
        <path d="M30 16 L30 42 L16 42 Z" fill="#e8dcc0"/>
        <path d="M12 45 H52 L46 52 H18 Z" fill="#c9a24a"/>
        <path d="M8 56 Q16 52 24 56 T40 56 T56 56" fill="none" stroke="#5fa8c8" stroke-width="2" stroke-linecap="round"/>
      </svg>
      <div>
        <h1>YACHT</h1>
        <p>サイコロ5つで役をつくる対戦ゲーム</p>
      </div>
    </div>
<?php if ($room !== ''): ?>
    <div class="share">
      <b>招待 <?= h($room) ?></b>
      <input type="text" id="share" readonly aria-label="招待リンク">
      <button class="btn ghost" id="copy" type="button">リンクをコピー</button>
    </div>
<?php endif; ?>
    <button class="help" type="button" onclick="document.getElementById('rules').showModal()">？ ルール</button>
  </header>
  <div class="rope" aria-hidden="true"></div>
<?php if ($error !== ''): ?>
  <p class="error"><?= h($error) ?></p>
<?php endif; ?>

<?php if ($room === ''): ?>
  <div class="lobby">
  <form class="card" method="post">
    <h2>部屋を作る</h2>
    <p class="muted" style="margin:0 0 10px">部屋を作ると対戦用のリンクができます。そのリンクを相手に送れば一緒に遊べます（2〜4人）。</p>
    <input type="hidden" name="action" value="create">
    <div class="row">
      <input type="text" name="name" maxlength="12" placeholder="あなたの名前" value="<?= h($defaultName) ?>" required>
      <button class="btn">部屋を作る</button>
    </div>
  </form>
  <form class="card" method="get">
    <h2>部屋コードで入る</h2>
    <div class="row">
      <input type="text" name="code" maxlength="6" placeholder="例：K7QH2M" style="text-transform:uppercase" required>
      <button class="btn ghost">入る</button>
    </div>
    <p class="muted" style="margin:10px 0 0;font-size:13px">遊び方は右上の <b>？ ルール</b> からいつでも見られます。</p>
  </form>
  </div>
<?php else: ?>
  <p class="warn" id="localWarn" hidden>今のURLは <b>localhost</b> です。他の人には、この部分をこのPCのIPアドレス（PowerShell で <code>ipconfig</code> → IPv4 アドレス）に変えて送ってください。</p>
  <div id="app"><p class="card muted">読み込み中…</p></div>
<?php endif; ?>

  <dialog class="rules" id="rules">
    <div class="rules-head"><b>ルール・役の一覧</b><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">閉じる ✕</button></div>
    <div class="rules-body">
    <div>
    <h3>ゴール</h3>
    <p class="goal">サイコロ5つで「役」をつくり、<b>12個の役のマスを全部うめたとき、合計点が一番高い人の勝ち</b>です。全員が1マスずつうめて1ラウンド、全12ラウンドです。</p>

    <h3>自分の番の流れ</h3>
    <ol class="steps">
      <li><b>振る</b><span>「サイコロを振る」を押すと5つ全部が転がります。</span></li>
      <li><b>残して振り直す（2回まで）</b><span>残したいサイコロをクリックすると <em>KEEP</em> になり、次はそれ以外だけ振り直します。もう一度クリックで解除。</span></li>
      <li><b>点数表に記入する</b><span>点数表の数字をクリックして、役を1つ選びます。数字はその役に記入したときの点です。記入すると次の人の番。</span></li>
    </ol>
    <p class="note">⚠ 毎回どこか1マスに必ず記入します。どの役にも合わないときは、<b>どこかに0点を書く</b>ことになります（緑色の数字＝点が入る役）。</p>


    <h3>ボーナスとコツ</h3>
    <ul class="tips">
      <li><b>ボーナス +<?= YACHT_BONUS ?>点</b>：「1の目」〜「6の目」の合計が <?= YACHT_BONUS_LINE ?>点以上になるともらえます。各目を<b>3つずつ</b>そろえるとちょうど63点です。</li>
      <li>ヨット（50点）やB.ストレート（30点）は点が大きいので、狙えそうなら振り直しで粘る価値があります。</li>
      <li>何もそろわなかったときは「チョイス」か「1の目」に書くと、損が少なくすみます。</li>
    </ul>
    </div>
    <div>
    <h3>役の一覧</h3>
    <div class="ex-list">
<?php foreach (YACHT_EXAMPLES as [$name, $how, $dice, $point]): ?>
      <div class="ex">
        <div class="ex-name"><?= h($name) ?></div>
        <div class="ex-how"><?= h($how) ?></div>
        <div class="ex-dice"><?= mini_dice($dice) ?><span class="ex-pt">→ <?= h($point) ?></span></div>
      </div>
<?php endforeach; ?>
    </div>
    </div>
    </div>
  </dialog>
</div>
<script>
// ルールの外側（暗い部分）をクリックしても閉じる
document.getElementById('rules').addEventListener('click', (e) => { if (e.target.id === 'rules') e.target.close(); });
</script>

<?php if ($room !== ''): ?>
<script>
const ROOM = <?= json_encode($room) ?>;
const DEFAULT_NAME = <?= json_encode($defaultName, JSON_UNESCAPED_UNICODE) ?>;
const CATS = <?= json_encode(YACHT_CATEGORIES, JSON_UNESCAPED_UNICODE) ?>;
const UPPER = <?= json_encode(YACHT_UPPER) ?>;
const MAX_ROLLS = <?= YACHT_MAX_ROLLS ?>;
const MAX_PLAYERS = <?= YACHT_MAX_PLAYERS ?>;
const BONUS_LINE = <?= YACHT_BONUS_LINE ?>;
// サイコロの目ごとの点の位置（3×3マスの番号）
const PIPS = {1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8], 5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8]};

const app = document.getElementById('app');
let room = null;
let held = [false, false, false, false, false];   // 自分の番でのキープ（振るときに送る）
let rolling = false;
let busy = false;
let view = 'dice';   // スマホで表示中のタブ（dice / sheet）

// ---------- 共有リンク ----------
const shareUrl = location.origin + location.pathname + '?room=' + ROOM;
const share = document.getElementById('share');
share.value = shareUrl;
document.getElementById('localWarn').hidden = !['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);
document.getElementById('copy').onclick = async (e) => {
  try { await navigator.clipboard.writeText(shareUrl); }
  catch { share.select(); document.execCommand('copy'); }   // http（LAN）では clipboard API が使えないため
  e.target.textContent = 'コピーしました';
  setTimeout(() => e.target.textContent = 'リンクをコピー', 1500);
};

// ---------- 通信 ----------
async function poll() {
  if (busy) return;
  try {
    const res = await fetch(`yacht_api.php?room=${ROOM}&action=state&v=${room ? room.version : 0}`, {cache: 'no-store'});
    const data = await res.json();
    if (data.error) return showError(data.error);
    if (data.changed) apply(data.room);
  } catch { /* 一時的な通信エラーは次のポーリングで回復する */ }
}

async function send(action, fields = {}) {
  busy = true;
  const body = new FormData();
  body.append('room', ROOM);
  body.append('action', action);
  for (const [k, v] of Object.entries(fields)) {
    [].concat(v).forEach(x => body.append(Array.isArray(v) ? k + '[]' : k, x));
  }
  try {
    const res = await fetch('yacht_api.php', {method: 'POST', body});
    const data = await res.json();
    if (data.error) showError(data.error); else apply(data.room);
  } catch { showError('通信に失敗しました'); }
  busy = false;
}

function showError(msg) {
  const t = document.createElement('p');
  t.className = 'error toast';
  t.textContent = msg;
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 2500);
}

function apply(next) {
  const prev = room;
  if (prev && next.version < prev.version) return;   // 追い越された古い応答は捨てる
  // 新しく振られたら転がる演出。手番か投数が変わったらキープを取り直す
  rolling = prev && next.status === 'playing' && next.rolls > 0 &&
            (next.rolls !== prev.rolls || next.turn !== prev.turn);
  if (!prev || next.rolls !== prev.rolls || next.turn !== prev.turn || next.status !== prev.status) {
    held = next.held.slice();
  }
  // 手番が変わったらサイコロのタブへ、終わったら点数表のタブへ
  if (prev && (next.turn !== prev.turn || next.status !== prev.status)) view = next.status === 'finished' ? 'sheet' : 'dice';
  room = next;
  render();
}

// ---------- 表示 ----------
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

function scoreOf(cat, dice) {
  const counts = {};
  dice.forEach(d => counts[d] = (counts[d] || 0) + 1);
  const sum = dice.reduce((a, b) => a + b, 0);
  const vals = Object.values(counts).sort();
  const has = run => run.every(n => dice.includes(n));
  const face = UPPER.indexOf(cat) + 1;
  if (face > 0) return (counts[face] || 0) * face;
  switch (cat) {
    case 'choice':    return sum;
    case 'fourkind':  return Math.max(...vals) >= 4 ? sum : 0;
    case 'fullhouse': return (vals.join() === '2,3' || vals.join() === '5') ? sum : 0;
    case 'sstraight': return (has([1,2,3,4]) || has([2,3,4,5]) || has([3,4,5,6])) ? 15 : 0;
    case 'lstraight': return (has([1,2,3,4,5]) || has([2,3,4,5,6])) ? 30 : 0;
    case 'yacht':     return vals.length === 1 ? 50 : 0;
  }
  return 0;
}

function dieHtml(value, i, opts) {
  const cls = ['die', 'f' + value];
  if (opts.blank) cls.push('blank');
  if (opts.held) cls.push('held');
  if (opts.can) cls.push('can');
  if (opts.roll) cls.push('roll');
  const cells = opts.blank ? '' : Array.from({length: 9}, (_, k) => PIPS[value].includes(k) ? '<span></span>' : '<b></b>').join('');
  return `<button type="button" class="${cls.join(' ')}" data-die="${i}" aria-label="${value}の目${opts.held ? '（キープ）' : ''}">${cells}</button>`;
}

function render() {
  const r = room;
  const myTurn = r.status === 'playing' && r.controls.includes(r.turn);   // 自分か、開発者モードのダミーの番
  const hasSheet = r.status !== 'waiting';
  const canScore = myTurn && r.rolls > 0;
  let html = `<div class="game${hasSheet ? ' has-sheet' : ''}" data-view="${view}">`;
  if (hasSheet) {
    html += `<div class="tabs"><button type="button" data-view="dice" class="${view === 'dice' ? 'on' : ''}">サイコロ</button>
      <button type="button" data-view="sheet" class="${view === 'sheet' ? 'on' : ''}">点数表${canScore ? '<span class="badge">記入</span>' : ''}</button></div>`;
  }
  html += '<div class="main">';

  // プレイヤー一覧
  html += '<div class="players">';
  r.players.forEach((p, i) => {
    const now = r.status === 'playing' && r.turn === i;
    html += `<div class="pl${now ? ' now' : ''}" style="--c:var(--p${i})">
      <div class="n">${esc(p.name)}${i === r.me ? ' <span class="tag">あなた</span>' : p.npc ? ' <span class="tag">NPC</span>' : r.controls.includes(i) ? ' <span class="tag">DEV操作</span>' : ''}${i === 0 ? ' <span class="tag">ホスト</span>' : ''}</div>
      <div class="t">${p.total}<small>点</small></div></div>`;
  });
  html += '</div>';

  if (r.status === 'waiting') {
    html += `<div class="board"><p class="turn-msg"><span class="round">CREW ${r.players.length} / ${MAX_PLAYERS}</span></p>`;
    if (r.me === null) {
      if (r.players.length >= MAX_PLAYERS) {
        html += '<p class="turn-msg">満員です</p>';
      } else {
        html += `<p class="turn-msg">名前を入れて参加しよう</p>
          <form class="row" id="joinForm" style="width:100%;max-width:420px">
            <input type="text" name="name" maxlength="12" placeholder="あなたの名前" value="${esc(DEFAULT_NAME)}" required>
            <button class="btn">参加する</button></form>`;
      }
    } else if (r.host) {
      html += `<p class="turn-msg">乗組員を待っています</p>
        <p class="muted" style="margin:0">上のリンクを相手に送るか、NPC を入れてください</p>
        <div class="row" style="justify-content:center">
          <button class="btn ghost" data-act="npc_add" ${r.players.length >= MAX_PLAYERS ? 'disabled' : ''}>NPCを追加</button>
          <button class="btn ghost" data-act="npc_remove" ${r.players.some(p => p.npc) ? '' : 'disabled'}>NPCを外す</button>
        </div>
        <button class="btn big" data-act="start" ${r.players.length < 2 ? 'disabled' : ''}>ゲーム開始</button>`;
    } else {
      html += `<p class="turn-msg">ホストの開始を待っています…</p>`;
    }
    html += '</div>';
  }

  if (r.status === 'finished') {
    const best = Math.max(...r.players.map(p => p.total));
    const winners = r.players.filter(p => p.total === best).map(p => esc(p.name)).join('・');
    html += `<div class="card result"><div class="big">🏆 ${winners} の勝ち！</div><p style="margin:4px 0 10px">${best} 点</p>
      ${r.host ? '<button class="btn ghost" data-act="rematch">もう一度対戦</button>' : '<p class="muted" style="margin:0">ホストが再戦を始めると次のゲームになります</p>'}</div>`;
  }

  if (r.status === 'playing') {
    const cur = r.players[r.turn];
    const left = MAX_ROLLS - r.rolls;
    const canHold = myTurn && r.rolls > 0 && left > 0;
    html += '<div class="board">';
    html += `<p class="turn-msg"><span class="round">ROUND ${r.round} / 12</span>${myTurn ? (r.turn === r.me ? 'あなたの番です' : esc(cur.name) + ' の番（あなたが操作）') : esc(cur.name) + (cur.npc ? ' の番（考え中…）' : ' の番')}${r.me === null ? '（観戦中）' : ''}</p>`;
    html += '<div class="dice">' + r.dice.map((d, i) => dieHtml(d, i, {
      blank: r.rolls === 0, held: r.rolls > 0 && (myTurn ? held[i] : r.held[i]), can: canHold, roll: rolling && !(myTurn ? held[i] : r.held[i]),
    })).join('') + '</div>';
    html += '<div class="rolls-left">ROLLS ' + Array.from({length: MAX_ROLLS}, (_, k) => `<i class="${k < left ? 'on' : ''}"></i>`).join('') + '</div>';
    if (myTurn) {
      html += `<button class="btn big" data-act="roll" ${left === 0 ? 'disabled' : ''}>${r.rolls === 0 ? 'サイコロを振る' : left > 0 ? `振り直す（あと${left}回）` : '役を選んでください'}</button>`;
      html += `<p class="muted" style="margin:0;font-size:12px">${r.rolls === 0 ? '振ったあと、サイコロをクリックでキープできます' : 'サイコロをクリックでキープ ／ 点数表の数字をクリックで記入'}</p>`;
    }
    html += '</div>';
  }

  html += '<div class="card logbox"><ol class="log">' + r.log.slice(-3).map(l => `<li>${esc(l)}</li>`).join('') + '</ol></div>';
  if (r.dev) html += devPanel(r, myTurn);
  html += '</div>';

  // 点数表
  if (hasSheet) {
    html += '<div class="side card sheet-wrap"><table class="sheet"><colgroup><col class="c0"></colgroup><thead><tr><th>SCORE</th>';
    r.players.forEach((p, i) => html += `<th title="${esc(p.name)}"><span class="dot" style="background:var(--p${i})"></span>${esc(p.name)}</th>`);
    html += '</tr></thead><tbody>';
    const row = cat => {
      let tr = `<tr><td class="cat" title="${esc(CATS[cat][1])}">${esc(CATS[cat][0])}</td>`;
      r.players.forEach((p, i) => {
        const v = p.scores[cat];
        const mine = i === r.me;
        const active = myTurn && i === r.turn;
        if (v !== null) tr += `<td class="${mine ? 'mine' : ''}">${v}</td>`;
        else if (active && r.rolls > 0) {
          const s = scoreOf(cat, r.dice);
          tr += `<td class="mine"><button class="pick${s > 0 ? ' good' : ''}" data-cat="${cat}">${s}</button></td>`;
        } else tr += `<td class="${mine ? 'mine' : ''} muted">-</td>`;
      });
      return tr + '</tr>';
    };
    UPPER.forEach(c => html += row(c));
    html += '<tr class="sum"><td title="1〜6の目の合計が' + BONUS_LINE + '点以上でボーナス">小計 <small>/ ' + BONUS_LINE + '</small></td>' + r.players.map(p => `<td>${p.upper}</td>`).join('') + '</tr>';
    html += '<tr class="sum"><td>ボーナス</td>' + r.players.map(p => `<td>${p.bonus ? '+' + p.bonus : '-'}</td>`).join('') + '</tr>';
    Object.keys(CATS).filter(c => !UPPER.includes(c)).forEach(c => html += row(c));
    html += '<tr class="total"><td>合計</td>' + r.players.map(p => `<td>${p.total}</td>`).join('') + '</tr>';
    html += '</tbody></table></div>';
  }

  html += '</div>';
  const typing = app.querySelector('#joinForm input');   // 入力途中の名前を消さない
  const typed = typing ? typing.value : null;
  app.innerHTML = html;
  const input = app.querySelector('#joinForm input');
  if (input && typed !== null) input.value = typed;
  rolling = false;
}

// ---------- 開発者モード ----------
let devDice = [1, 1, 1, 1, 1];
const DEV_PRESETS = {'ヨット': [6, 6, 6, 6, 6], 'B.スト': [2, 3, 4, 5, 6], 'S.スト': [1, 2, 3, 4, 6], 'フルハウス': [3, 3, 3, 5, 5], 'フォー': [4, 4, 4, 4, 1]};

function devPanel(r, myTurn) {
  const canAdd = r.status === 'waiting' && r.me !== null && r.players.length < MAX_PLAYERS;
  const canRoll = myTurn && r.rolls < MAX_ROLLS;
  const selects = devDice.map((d, i) => `<select data-devdie="${i}">${[1, 2, 3, 4, 5, 6].map(n => `<option${n === d ? ' selected' : ''}>${n}</option>`).join('')}</select>`).join('');
  const presets = Object.keys(DEV_PRESETS).map(k => `<button type="button" class="dev-chip" data-preset="${esc(k)}">${esc(k)}</button>`).join('');
  return `<div class="dev">
    <div class="dev-head"><b>DEV MODE</b><button type="button" class="dev-chip" data-act="dev_off">OFF</button></div>
    <p class="dev-hint">D→E→V キーでも開閉 ／ 相手には見えません</p>
    <div class="dev-sec"><span>1人でテスト</span>
      <button type="button" class="dev-btn" data-act="dev_add" ${canAdd ? '' : 'disabled'}>ダミーを追加</button>
      <small>${r.status === 'waiting' ? 'ダミーの番はこの画面で操作できます' : '追加はゲーム開始前のみ'}</small></div>
    <div class="dev-sec"><span>次の出目を指定</span>
      <div class="dev-dice">${selects}</div>
      <div class="dev-presets">${presets}</div>
      <button type="button" class="dev-btn" data-act="dev_dice" ${canRoll ? '' : 'disabled'}>この目で振る</button>
      <small>${canRoll ? '次に振ったときこの目が出ます（1回分使う・キープは解除）' : myTurn ? 'もう振れません。役を選んでください' : '操作できる番のときだけ使えます'}</small></div>
  </div>`;
}

app.addEventListener('change', (e) => {
  const sel = e.target.closest('[data-devdie]');
  if (sel) devDice[+sel.dataset.devdie] = +sel.value;
});

// D→E→V と続けて押すと開発者モードを切り替える（入力欄に文字を打っているときは無視）
let keyBuf = '';
document.addEventListener('keydown', (e) => {
  if (!room || e.ctrlKey || e.altKey || e.metaKey || e.target.closest('input, select, textarea')) return;
  keyBuf = (keyBuf + e.key.toLowerCase()).slice(-3);
  if (keyBuf === 'dev') {
    keyBuf = '';
    send(room.dev ? 'dev_off' : 'dev_on');
  }
});

// ---------- 操作 ----------
app.addEventListener('click', (e) => {
  const tab = e.target.closest('[data-view]');
  if (tab && tab.tagName === 'BUTTON') {
    view = tab.dataset.view;
    return render();
  }
  const preset = e.target.closest('[data-preset]');
  if (preset) {
    devDice = DEV_PRESETS[preset.dataset.preset].slice();
    return render();
  }
  const die = e.target.closest('.die.can');
  if (die) {
    const i = +die.dataset.die;
    held[i] = !held[i];
    return render();
  }
  const act = e.target.closest('[data-act]');
  if (act && !busy) {
    const name = act.dataset.act;
    if (name === 'roll') return send('roll', {held: held.map((h, i) => h ? i : -1).filter(i => i >= 0)});
    if (name === 'dev_dice') return send('dev_dice', {dice: devDice});
    return send(name);
  }
  const pick = e.target.closest('.pick');
  if (pick && !busy) send('score', {category: pick.dataset.cat});
});
app.addEventListener('submit', (e) => {
  if (e.target.id !== 'joinForm') return;
  e.preventDefault();
  send('join', {name: e.target.querySelector('input[name=name]').value});
});

poll();
setInterval(poll, 1000);
</script>
<?php endif; ?>
</body>
</html>
