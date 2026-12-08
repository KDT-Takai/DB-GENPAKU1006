<?php
// ヨットの通信用API（画面から1秒ごとに state を問い合わせ、操作は POST で送る）
require_once __DIR__ . '/yacht_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$code   = strtoupper((string)($_REQUEST['room'] ?? ''));
$action = (string)($_REQUEST['action'] ?? 'state');
if (!yacht_valid_code($code)) {
    reply(['error' => '部屋コードが正しくありません'], 400);
}
yacht_ensure_table();

// セッションを書き換える操作以外は、すぐ閉じて他のリクエストを待たせない
if (!in_array($action, ['join', 'dev_on', 'dev_off', 'dev_add'], true)) {
    session_write_close();
}
$token = yacht_token($code);

function reply_state(string $code, ?string $token, int $known = 0): void
{
    $room = yacht_load($code);
    if ($room === null) {
        reply(['error' => '部屋が見つかりません'], 404);
    }
    [$state, $version] = $room;
    if ($known === $version) {
        reply(['changed' => false]);
    }
    $public = yacht_public($state, $version, yacht_player_index($state, $token), yacht_controls($state, $token, $code));
    reply(['changed' => true, 'room' => $public]);
}

if ($action === 'state') {
    yacht_npc_drive($code);   // NPC の番なら1手進めてから返す
    reply_state($code, $token, (int)($_GET['v'] ?? 0));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(['error' => 'POST で送ってください'], 405);
}

// 開発者モードの ON / OFF（部屋の状態は変えない）
if ($action === 'dev_on' || $action === 'dev_off') {
    $_SESSION['yacht_dev'] = $action === 'dev_on';
    reply_state($code, $token);
}
if (str_starts_with($action, 'dev_') && !yacht_dev()) {
    reply(['error' => '開発者モードが OFF です'], 403);
}

$error = yacht_update($code, function (array &$s) use ($action, &$token, $code) {
    $me = yacht_player_index($s, $token);

    if ($action === 'join') {
        if ($me !== null) {
            return null;
        }
        if ($s['status'] !== 'waiting') {
            return 'ゲームはもう始まっています';
        }
        if (count($s['players']) >= YACHT_MAX_PLAYERS) {
            return '満員です（最大' . YACHT_MAX_PLAYERS . '人）';
        }
        $name = yacht_clean_name((string)($_POST['name'] ?? ''));
        if ($name === '') {
            return '名前を入れてください';
        }
        $player         = yacht_new_player($name);
        $s['players'][] = $player;
        $s['log'][]     = $name . ' が参加しました';
        $_SESSION['yacht'][$code] = $token = $player['token'];
        return null;
    }

    if ($me === null) {
        return 'この部屋に参加していません';
    }

    // 開発者モード：ダミーのプレイヤーを追加する。ダミーの番はこのブラウザで操作する
    if ($action === 'dev_add') {
        if ($s['status'] !== 'waiting') {
            return 'ダミーはゲーム開始前に追加してください';
        }
        if (count($s['players']) >= YACHT_MAX_PLAYERS) {
            return '満員です（最大' . YACHT_MAX_PLAYERS . '人）';
        }
        $player         = yacht_new_player('ダミー' . count($s['players']));
        $s['players'][] = $player;
        $s['log'][]     = $player['name'] . ' が参加しました（開発者モード）';
        $_SESSION['yacht_dummies'][$code][] = $player['token'];
        return null;
    }

    // NPC（コンピューター）の追加・削除。ホストがゲーム開始前にできる
    if ($action === 'npc_add' || $action === 'npc_remove') {
        if ($me !== 0) {
            return 'NPC を入れられるのはホストだけです';
        }
        if ($s['status'] !== 'waiting') {
            return 'NPC はゲーム開始前に入れてください';
        }
        if ($action === 'npc_add') {
            if (count($s['players']) >= YACHT_MAX_PLAYERS) {
                return '満員です（最大' . YACHT_MAX_PLAYERS . '人）';
            }
            $n = count(array_filter($s['players'], fn($p) => !empty($p['npc']))) + 1;
            $s['players'][] = yacht_new_player('NPC' . $n, true);
            $s['log'][]     = 'NPC' . $n . ' が参加しました';
            return null;
        }
        foreach (array_reverse(array_keys($s['players'])) as $i) {
            if (!empty($s['players'][$i]['npc'])) {
                $s['log'][] = $s['players'][$i]['name'] . ' が抜けました';
                array_splice($s['players'], $i, 1);
                return null;
            }
        }
        return 'NPC がいません';
    }

    if ($action === 'start' || $action === 'rematch') {
        if ($me !== 0) {
            return '開始できるのは部屋を作った人だけです';
        }
        if ($action === 'start' && $s['status'] !== 'waiting') {
            return 'もう始まっています';
        }
        if ($action === 'rematch' && $s['status'] !== 'finished') {
            return 'まだゲーム中です';
        }
        if (count($s['players']) < 2) {
            return '2人以上集まってから始めてください';
        }
        foreach ($s['players'] as &$p) {
            $p['scores'] = array_fill_keys(array_keys(YACHT_CATEGORIES), null);
        }
        unset($p);
        $s['status']    = 'playing';
        $s['result_id'] = null;
        $s['turn']      = 0;
        $s['round']     = 1;
        $s['rolls']     = 0;
        $s['held']      = [false, false, false, false, false];
        $s['log'][]     = $action === 'start' ? 'ゲーム開始！' : 'もう一度対戦！';
        return null;
    }

    if ($s['status'] !== 'playing') {
        return 'ゲーム中ではありません';
    }
    // 自分の番か、開発者モードで追加したダミーの番なら操作できる
    if (!in_array($s['turn'], yacht_controls($s, $token, $code), true)) {
        return 'あなたの番ではありません';
    }
    $me = $s['turn'];

    // 開発者モード：指定した目が出たことにして1回振る（振れる回数を1回使う）
    if ($action === 'dev_dice') {
        if ($s['rolls'] >= YACHT_MAX_ROLLS) {
            return 'もう振れません。役を選んでください';
        }
        $dice = array_map('intval', (array)($_POST['dice'] ?? []));
        if (count($dice) !== 5 || min($dice) < 1 || max($dice) > 6) {
            return '出目は1〜6を5つ指定してください';
        }
        $s['dice']  = $dice;
        $s['held']  = [false, false, false, false, false];
        $s['rolls']++;
        return null;
    }

    if ($action === 'roll') {
        if ($s['rolls'] >= YACHT_MAX_ROLLS) {
            return 'もう振れません。役を選んでください';
        }
        // 1投目はキープなし。2投目以降はブラウザから送られたキープを使う
        $held = [false, false, false, false, false];
        if ($s['rolls'] > 0) {
            $sent = array_map('intval', (array)($_POST['held'] ?? []));
            foreach ($sent as $i) {
                if ($i >= 0 && $i < 5) {
                    $held[$i] = true;
                }
            }
        }
        yacht_do_roll($s, $held);
        return null;
    }

    if ($action === 'score') {
        $cat = (string)($_POST['category'] ?? '');
        if (!array_key_exists($cat, YACHT_CATEGORIES)) {
            return '役が正しくありません';
        }
        if ($s['rolls'] === 0) {
            return '先にサイコロを振ってください';
        }
        if ($s['players'][$me]['scores'][$cat] !== null) {
            return 'その役はもう使っています';
        }
        yacht_do_score($s, $cat);
        return null;
    }

    return '不明な操作です';
});

if ($error !== null) {
    reply(['error' => $error], 400);
}
reply_state($code, $token);
