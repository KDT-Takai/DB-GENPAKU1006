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
const YACHT_NPC_WAIT    = 0.8;  // NPC が次の操作をするまでの秒数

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

// テーブル（中身は sql/yacht.sql と同じ）
const YACHT_TABLES = [
    <<<'SQL'
    CREATE TABLE IF NOT EXISTS yacht_rooms (
        code       CHAR(6)  NOT NULL PRIMARY KEY                COMMENT '部屋コード（URLの ?room=）',
        state      JSON     NOT NULL                            COMMENT 'ゲームの状態',
        version    INT      NOT NULL DEFAULT 1                  COMMENT '更新のたびに+1。画面はこれで変化を検知する',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦部屋'
    SQL,
    <<<'SQL'
    CREATE TABLE IF NOT EXISTS yacht_results (
        id           INT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
        room_code    CHAR(6)  NOT NULL                          COMMENT 'どの部屋の対戦か',
        player_count TINYINT  NOT NULL                          COMMENT '参加人数（NPC含む）',
        finished_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '終わった日時',
        INDEX (finished_at),
        FOREIGN KEY (room_code) REFERENCES yacht_rooms (code)
    ) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦結果'
    SQL,
    <<<'SQL'
    CREATE TABLE IF NOT EXISTS yacht_result_players (
        id          INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
        result_id   INT         NOT NULL                        COMMENT 'yacht_results.id',
        seat        TINYINT     NOT NULL                        COMMENT '手番の順（0から）',
        name        VARCHAR(12) NOT NULL                        COMMENT 'プレイヤー名',
        is_npc      TINYINT(1)  NOT NULL DEFAULT 0              COMMENT '1ならNPC',
        place       TINYINT     NOT NULL                        COMMENT '順位（同点は同じ順位）',
        total       INT         NOT NULL                        COMMENT '合計点（ボーナス込み）',
        upper_total INT         NOT NULL                        COMMENT '上段（1〜6の目）の合計',
        bonus       INT         NOT NULL                        COMMENT '上段ボーナス（0 か 35）',
        ones        INT NOT NULL, twos INT NOT NULL, threes INT NOT NULL,
        fours       INT NOT NULL, fives INT NOT NULL, sixes INT NOT NULL,
        choice      INT NOT NULL, fourkind INT NOT NULL, fullhouse INT NOT NULL,
        sstraight   INT NOT NULL, lstraight INT NOT NULL, yacht INT NOT NULL,
        INDEX (total),
        INDEX (name),
        FOREIGN KEY (result_id) REFERENCES yacht_results (id) ON DELETE CASCADE
    ) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦結果（プレイヤーごと）'
    SQL,
];

// テーブルがなければ作る
function yacht_ensure_table(): void
{
    static $done = false;
    if (!$done) {
        foreach (YACHT_TABLES as $sql) {
            yacht_db()->exec($sql);
        }
        $done = true;
    }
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

function yacht_new_player(string $name, bool $npc = false): array
{
    return [
        'token'  => bin2hex(random_bytes(16)),
        'name'   => $name,
        'npc'    => $npc,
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
        // 終わった瞬間に結果を保存する（同じトランザクションなので二重に保存されない）
        if ($state['status'] === 'finished' && empty($state['result_id'])) {
            $state['result_id'] = yacht_save_result($code, $state);
        }
        $state['log'] = array_slice($state['log'], -8);
        $state['ts']  = microtime(true);   // 最後に更新した時刻（NPC の待ち時間に使う）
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
        $players[] = ['name' => $p['name'], 'npc' => !empty($p['npc']), 'scores' => $p['scores'], 'upper' => $upper, 'bonus' => $bonus, 'total' => $total];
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
        'result_id' => $state['result_id'] ?? null,
    ];
}

// ---------- 振る・記入（人も NPC も同じ処理を通す） ----------

// キープ（$held）以外のサイコロを振る
function yacht_do_roll(array &$s, array $held): void
{
    foreach ($s['dice'] as $i => &$d) {
        if (!$held[$i]) {
            $d = random_int(1, 6);
        }
    }
    unset($d);
    $s['held'] = $held;
    $s['rolls']++;
}

// 今の番の人が役 $cat に記入し、次の人へ回す。全員が12役を埋めたら終了
function yacht_do_score(array &$s, string $cat): void
{
    $me    = $s['turn'];
    $point = yacht_score($cat, $s['dice']);
    $s['players'][$me]['scores'][$cat] = $point;
    $s['log'][] = $s['players'][$me]['name'] . '：' . YACHT_CATEGORIES[$cat][0] . ' に ' . $point . ' 点';

    $s['rolls'] = 0;
    $s['held']  = [false, false, false, false, false];
    $s['turn']  = ($me + 1) % count($s['players']);
    if ($s['turn'] === 0) {
        $s['round']++;
    }
    if ($s['round'] > count(YACHT_CATEGORIES)) {
        $s['status'] = 'finished';
        $best = max(array_map(fn($p) => yacht_totals($p['scores'])[2], $s['players']));
        $winners = array_map(fn($p) => $p['name'],
            array_filter($s['players'], fn($p) => yacht_totals($p['scores'])[2] === $best));
        $s['log'][] = '🏆 ' . implode('・', $winners) . ' の勝ち！（' . $best . '点）';
    }
}

// ---------- NPC ----------

function yacht_npc_turn(array $s): bool
{
    return $s['status'] === 'playing' && !empty($s['players'][$s['turn']]['npc']);
}

// 役の「使う価値」。点数からその役の目安の点を引いたもの（上段は3個そろって0）
function yacht_npc_value(string $cat, array $dice): float
{
    $base = ['choice' => 22, 'fourkind' => 10, 'fullhouse' => 10, 'sstraight' => 8, 'lstraight' => 10, 'yacht' => 10];
    $i = array_search($cat, YACHT_UPPER, true);
    return yacht_score($cat, $dice) - ($i !== false ? ($i + 1) * 3 : $base[$cat]);
}

// 空いている役のうち、いちばん価値が高いもの
function yacht_npc_pick(array $dice, array $scores): string
{
    $best = null;
    $bestValue = -INF;
    foreach ($scores as $cat => $v) {
        if ($v === null && ($value = yacht_npc_value($cat, $dice)) > $bestValue) {
            [$best, $bestValue] = [$cat, $value];
        }
    }
    return $best;
}

// もう振らずに記入していい出目か（ヨット・ストレート・フルハウスができた）
function yacht_npc_done(array $dice, array $scores): bool
{
    foreach (['yacht', 'lstraight', 'fullhouse'] as $cat) {
        if ($scores[$cat] === null && yacht_score($cat, $dice) > 0) {
            return true;
        }
    }
    return $scores['sstraight'] === null && $scores['lstraight'] !== null && yacht_score('sstraight', $dice) > 0;
}

// どのサイコロを残すか。ストレートを狙えるならつながった目、それ以外は一番多い目を残す
function yacht_npc_keep(array $dice, array $scores): array
{
    $held = [false, false, false, false, false];
    $keep = function (array $faces) use ($dice, &$held) {
        foreach ($faces as $f) {
            foreach ($dice as $i => $d) {
                if ($d === $f && !$held[$i]) {
                    $held[$i] = true;
                    break;
                }
            }
        }
    };

    if ($scores['sstraight'] === null || $scores['lstraight'] === null) {
        foreach ([[2, 3, 4, 5], [1, 2, 3, 4], [3, 4, 5, 6]] as $run) {
            if (count(array_intersect($run, $dice)) === 4) {
                $keep($run);
                return $held;
            }
        }
    }

    $counts = array_count_values($dice);
    krsort($counts);    // 同じ数なら大きい目を優先
    arsort($counts);
    $face = array_key_first($counts);
    if ($counts[$face] >= 2) {
        $keep(array_fill(0, $counts[$face], $face));
        // フルハウスが空いていて、もう1組ペアがあればそれも残す
        if ($scores['fullhouse'] === null && $counts[$face] <= 3) {
            foreach ($counts as $f => $n) {
                if ($f !== $face && $n >= 2) {
                    $keep([$f, $f]);
                    break;
                }
            }
        }
    }
    return $held;
}

// NPC の操作を1つ進める（振る or 記入）
function yacht_npc_step(array &$s): void
{
    $scores = $s['players'][$s['turn']]['scores'];
    if ($s['rolls'] === 0) {
        yacht_do_roll($s, [false, false, false, false, false]);
        return;
    }
    if ($s['rolls'] < YACHT_MAX_ROLLS && !yacht_npc_done($s['dice'], $scores)) {
        $held = yacht_npc_keep($s['dice'], $scores);
        if (in_array(false, $held, true)) {
            yacht_do_roll($s, $held);
            return;
        }
    }
    yacht_do_score($s, yacht_npc_pick($s['dice'], $scores));
}

// NPC の番で、前の操作から少し時間がたっていれば1手進める（画面の state 問い合わせから呼ぶ）
function yacht_npc_drive(string $code): void
{
    $ready = fn(array $s) => yacht_npc_turn($s) && microtime(true) - ($s['ts'] ?? 0) >= YACHT_NPC_WAIT;
    $room  = yacht_load($code);
    if ($room === null || !$ready($room[0])) {
        return;
    }
    yacht_update($code, function (array &$s) use ($ready) {
        if (!$ready($s)) {
            return '';   // ほかのリクエストが先に進めた
        }
        yacht_npc_step($s);
        return null;
    });
}

// ---------- 結果・ランキング ----------

// 終わった対戦を yacht_results / yacht_result_players に保存して、結果の id を返す
function yacht_save_result(string $code, array $s): int
{
    $pdo = yacht_db();
    $pdo->prepare('INSERT INTO yacht_results (room_code, player_count) VALUES (:code, :n)')
        ->execute([':code' => $code, ':n' => count($s['players'])]);
    $resultId = (int)$pdo->lastInsertId();

    $totals = array_map(fn($p) => yacht_totals($p['scores']), $s['players']);
    $cats   = array_keys(YACHT_CATEGORIES);
    $stmt   = $pdo->prepare('INSERT INTO yacht_result_players
        (result_id, seat, name, is_npc, place, total, upper_total, bonus, ' . implode(', ', $cats) . ')
        VALUES (:result_id, :seat, :name, :is_npc, :place, :total, :upper, :bonus, :' . implode(', :', $cats) . ')');
    foreach ($s['players'] as $i => $p) {
        [$upper, $bonus, $total] = $totals[$i];
        // 自分より点が高い人の数 + 1 が順位（同点は同じ順位）
        $place  = 1 + count(array_filter($totals, fn($t) => $t[2] > $total));
        $params = [':result_id' => $resultId, ':seat' => $i, ':name' => $p['name'], ':is_npc' => (int)!empty($p['npc']),
                   ':place' => $place, ':total' => $total, ':upper' => $upper, ':bonus' => $bonus];
        foreach ($cats as $cat) {
            $params[':' . $cat] = (int)$p['scores'][$cat];
        }
        $stmt->execute($params);
    }
    return $resultId;
}
