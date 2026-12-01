-- ==========================================================
-- ヨット（サイコロ対戦）用テーブル
-- 実行: mysql -uroot -p < /root/sql/yacht.sql
-- ※ yacht.php を開いたときにも自動で作られる
-- ==========================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS yacht_db DEFAULT CHARACTER SET utf8mb4;
USE yacht_db;

-- 対戦部屋。ゲームの状態（プレイヤー・出目・点数表）を state に JSON でまとめて持つ
CREATE TABLE IF NOT EXISTS yacht_rooms (
    code       CHAR(6)  NOT NULL PRIMARY KEY,                -- 部屋コード（URLの ?room=）
    state      JSON     NOT NULL,                            -- ゲームの状態
    version    INT      NOT NULL DEFAULT 1,                  -- 更新のたびに+1。画面はこれで変化を検知する
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) DEFAULT CHARSET = utf8mb4;
