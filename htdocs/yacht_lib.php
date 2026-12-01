<?php
// ヨット（サイコロ5個の役づくりゲーム）の共通処理
// 部屋の状態は yacht_rooms テーブルに JSON でまとめて保存する

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

const YACHT_MAX_PLAYERS = 4;
const YACHT_MAX_ROLLS   = 3;
const YACHT_BONUS_LINE  = 63;   // 上段の合計がこれ以上でボーナス
const YACHT_BONUS       = 35;

// 役：キー => [表示名, 説明]
const YACHT_CATEGORIES = [
    'ones'     => ['1の目',       '1の目の合計'],
    'twos'     => ['2の目',       '2の目の合計'],
    'threes'   => ['3の目',       '3の目の合計'],
    'fours'    => ['4の目',       '4の目の合計'],
    'fives'    => ['5の目',       '5の目の合計'],
    'sixes'    => ['6の目',       '6の目の合計'],
    'choice'   => ['チョイス',     '5個の合計'],
    'fourkind' => ['フォーダイス', '同じ目が4個以上で5個の合計'],
    'fullhouse'=> ['フルハウス',   '3個＋2個（5個同じも可）で5個の合計'],
    'sstraight'=> ['S.ストレート', '4つ連続で15点'],
    'lstraight'=> ['B.ストレート', '5つ連続で30点'],
    'yacht'    => ['ヨット',       '5個すべて同じで50点'],
];
const YACHT_UPPER = ['ones', 'twos', 'threes', 'fours', 'fives', 'sixes'];

// ヨット専用のDB。initialize.sql（forge_db）を流していなくても動くように、なければ作る
function yacht_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=mysql;charset=utf8mb4', 'root', 'p@ssword', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS yacht_db DEFAULT CHARACTER SET utf8mb4');
        $pdo->exec('USE yacht_db');
    }
    return $pdo;
}

// テーブルがなければ作る
function yacht_ensure_table(): void
{
    yacht_db()->exec('CREATE TABLE IF NOT EXISTS yacht_rooms (
        code       CHAR(6)  NOT NULL PRIMARY KEY,
        state      JSON     NOT NULL,
        version    INT      NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) DEFAULT CHARSET = utf8mb4');
}

function yacht_valid_code(string $code): bool
{
    return (bool)preg_match('/^[A-Z2-9]{6}$/', $code);
}

// このブラウザがその部屋で使っている秘密のトークン
function yacht_token(string $code): ?string
{
    return $_SESSION['yacht'][$code] ?? null;
}

function yacht_clean_name(string $name): string
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));   // 不正な文字コードなら空になる
    return mb_substr($name, 0, 12);
}

function yacht_new_player(string $name): array
{
    return [
        'token'  => bin2hex(random_bytes(16)),
        'name'   => $name,
        'scores' => array_fill_keys(array_keys(YACHT_CATEGORIES), null),
    ];
}

// 部屋を作り、作った人を1人目のプレイヤーにする。部屋コードを返す
function yacht_create_room(string $name): string
{
    yacht_ensure_table();
    $player = yacht_new_player($name);
    $state  = [
        'status'  => 'waiting',
        'players' => [$player],
        'turn'    => 0,
        'round'   => 1,
        'dice'    => [1, 1, 1, 1, 1],
        'held'    => [false, false, false, false, false],
        'rolls'   => 0,
        'log'     => [$name . ' が部屋を作りました'],
    ];
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 見間違えやすい I O 0 1 は使わない
    for ($try = 0; $try < 10; $try++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $stmt = yacht_db()->prepare('INSERT IGNORE INTO yacht_rooms (code, state) VALUES (:code, :state)');
        $stmt->execute([':code' => $code, ':state' => json_encode($state, JSON_UNESCAPED_UNICODE)]);
        if ($stmt->rowCount() === 1) {
            $_SESSION['yacht'][$code] = $player['token'];
            return $code;
        }
    }
    throw new RuntimeException('部屋コードを作れませんでした');
}

function yacht_load(string $code): ?array
{
    $stmt = yacht_db()->prepare('SELECT state, version FROM yacht_rooms WHERE code = :code');
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [json_decode($row['state'], true), (int)$row['version']];
}

// 行ロックを取って状態を書き換える。$fn が文字列を返したらエラーとして扱う
function yacht_update(string $code, callable $fn): ?string
{
    $pdo = yacht_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT state FROM yacht_rooms WHERE code = :code FOR UPDATE');
        $stmt->execute([':code' => $code]);
        $json = $stmt->fetchColumn();
        if ($json === false) {
            $pdo->rollBack();
            return '部屋が見つかりません';
        }
        $state = json_decode($json, true);
        $error = $fn($state);
        if (is_string($error)) {
            $pdo->rollBack();
            return $error;
        }
        $state['log'] = array_slice($state['log'], -8);
        $stmt = $pdo->prepare('UPDATE yacht_rooms SET state = :state, version = version + 1 WHERE code = :code');
        $stmt->execute([':state' => json_encode($state, JSON_UNESCAPED_UNICODE), ':code' => $code]);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function yacht_player_index(array $state, ?string $token): ?int
{
    if ($token === null) {
        return null;
    }
    foreach ($state['players'] as $i => $p) {
        if (hash_equals($p['token'], $token)) {
            return $i;
        }
    }
    return null;
}

// 出目 $dice で役 $cat を選んだときの点数
function yacht_score(string $cat, array $dice): int
{
    $counts = array_count_values($dice);
    $sum    = array_sum($dice);
    $faces  = array_flip(YACHT_UPPER);
    if (isset($faces[$cat])) {
        $face = $faces[$cat] + 1;
        return ($counts[$face] ?? 0) * $face;
    }
    $sorted = array_values($counts);
    sort($sorted);
    $has = fn(array $run) => count(array_intersect($run, $dice)) === count($run);
    switch ($cat) {
        case 'choice':
            return $sum;
        case 'fourkind':
            return max($counts) >= 4 ? $sum : 0;
        case 'fullhouse':
            return ($sorted === [2, 3] || $sorted === [5]) ? $sum : 0;
        case 'sstraight':
            return ($has([1, 2, 3, 4]) || $has([2, 3, 4, 5]) || $has([3, 4, 5, 6])) ? 15 : 0;
        case 'lstraight':
            return ($has([1, 2, 3, 4, 5]) || $has([2, 3, 4, 5, 6])) ? 30 : 0;
        case 'yacht':
            return count($counts) === 1 ? 50 : 0;
    }
    return 0;
}

// [上段合計, ボーナス, 総合計]
function yacht_totals(array $scores): array
{
    $upper = 0;
    $total = 0;
    foreach ($scores as $cat => $v) {
        if ($v === null) {
            continue;
        }
        $total += $v;
        if (in_array($cat, YACHT_UPPER, true)) {
            $upper += $v;
        }
    }
    $bonus = $upper >= YACHT_BONUS_LINE ? YACHT_BONUS : 0;
    return [$upper, $bonus, $total + $bonus];
}

// 開発者モード：URL の ?dev=1 か、画面で D→E→V と押すと ON になる（このブラウザのセッションだけ）
function yacht_dev(): bool
{
    return !empty($_SESSION['yacht_dev']);
}

// このブラウザが操作できるプレイヤーの番号（自分＋開発者モードで追加したダミー）
function yacht_controls(array $state, ?string $token, string $code): array
{
    $tokens = array_merge($token !== null ? [$token] : [], yacht_dev() ? ($_SESSION['yacht_dummies'][$code] ?? []) : []);
    $list   = [];
    foreach ($tokens as $t) {
        $i = yacht_player_index($state, $t);
        if ($i !== null) {
            $list[] = $i;
        }
    }
    return $list;
}

// ブラウザに返す形にする（他人のトークンは出さない）
function yacht_public(array $state, int $version, ?int $me, array $controls = []): array
{
    $players = [];
    foreach ($state['players'] as $p) {
        [$upper, $bonus, $total] = yacht_totals($p['scores']);
        $players[] = ['name' => $p['name'], 'scores' => $p['scores'], 'upper' => $upper, 'bonus' => $bonus, 'total' => $total];
    }
    return [
        'version' => $version,
        'status'  => $state['status'],
        'players' => $players,
        'turn'    => $state['turn'],
        'round'   => $state['round'],
        'dice'    => $state['dice'],
        'held'    => $state['held'],
        'rolls'   => $state['rolls'],
        'log'     => $state['log'],
        'me'       => $me,
        'host'     => $me === 0,
        'controls' => $controls,
        'dev'      => yacht_dev(),
    ];
}
