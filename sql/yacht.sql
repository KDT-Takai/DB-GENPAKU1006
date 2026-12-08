-- ==========================================================
-- ヨット（サイコロ対戦）用テーブル
-- 実行: mysql -uroot -p < /root/sql/yacht.sql
-- ※ yacht.php を開いたときにも自動で作られる
-- ==========================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS yacht_db DEFAULT CHARACTER SET utf8mb4;
USE yacht_db;

-- 対戦部屋。遊んでいる最中の状態（プレイヤー・出目・点数表）を state に JSON でまとめて持つ
CREATE TABLE IF NOT EXISTS yacht_rooms (
    code       CHAR(6)  NOT NULL PRIMARY KEY                COMMENT '部屋コード（URLの ?room=）',
    state      JSON     NOT NULL                            COMMENT 'ゲームの状態',
    version    INT      NOT NULL DEFAULT 1                  COMMENT '更新のたびに+1。画面はこれで変化を検知する',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦部屋';

-- 終わった対戦（1試合1行）。同じ部屋で再戦すると行が増える
CREATE TABLE IF NOT EXISTS yacht_results (
    id           INT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    room_code    CHAR(6)  NOT NULL                          COMMENT 'どの部屋の対戦か',
    player_count TINYINT  NOT NULL                          COMMENT '参加人数（NPC含む）',
    finished_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '終わった日時',
    INDEX (finished_at),
    FOREIGN KEY (room_code) REFERENCES yacht_rooms (code)
) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦結果';

-- 対戦ごとの各プレイヤーの成績（1人1行）。役ごとの点数も列で持つ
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
) DEFAULT CHARSET = utf8mb4 COMMENT = '対戦結果（プレイヤーごと）';
