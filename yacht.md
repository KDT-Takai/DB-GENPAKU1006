各種ファイルの処理や構成の説明文を記載
制作物：yacht
サイコロのヨットを作成

フォルダ構成
DB-GENPAKU1006
|-htdocs
| |-index.php
| |-info.php
| |-yacht.php
| |-yacht_api.php
| |-yacht_lib.php
| |-yacht_ranking.php
| |-yacht_result.php
| |-yacht_base.css
| 
|-mysql
| |-Dockerfile
| 
|-php
| |-Dockerfile
| |-php.ini
| |-php_apache2.conf
| 
|-sql
| |-yacht.sql
| 
|-storage
| |-sample.txt
| 
|-working
| |-Dockerfile
| 
|-docker-compose.yml
|-memo.txt
|-yacht.md

---htdocs\index.php---
yacht.phpに自動的に転送する処理

---htdocs\info.php---
myphp();あるけど多分使ってない　そもそも関数定義してない

---htdocs\yacht_api.php---
通信・ゲーム操作を管理するAPI
yacht.phpから呼ばれてJSONで返す
state：1秒ごとに状態を取りに来る　変わってなければchanged:falseだけ返す
join：部屋に参加（最大4人）
start/rematch：ゲーム開始・再戦　ホストだけできる
roll：サイコロを振る　1ターン3回まで　キープしたやつは振らない
score：役を選んで記入　全員12役埋まったら終わり
npc_add/npc_remove：NPCを入れる・外す　ホストがゲーム開始前にできる
dev_〇〇：開発者モード用（ダミー追加、出目指定）
NPCの番のときはstateが来たついでにNPCを1手進める（0.8秒あける）

---htdocs\yacht_lib.php---
共通の関数とか定数をまとめたやつ
DB接続、部屋作成、点数計算、合計の計算など
テーブルがなければここで勝手に作る
同時に操作されてもおかしくならないようにFOR UPDATEでロックしてから書き換えてる
ゲームが終わったらそのまま結果をyacht_results・yacht_result_playersに保存する
NPCの考え方もここ　ストレートが狙えたらつながった目、それ以外は一番多い目を残す
記入は空いてる役のうち点が一番おいしいやつを選ぶ

---htdocs\yacht.php---
画面本体　HTML・CSS・JSが全部入ってる
?roomなし→部屋を作る／コードで入る画面
?room=部屋コード→対戦画面　このURLを相手に送れば一緒に遊べる
?dev=1かD→E→Vキーで開発者モード
右上の「ランキング」からランキングへ　終わったら「リザルトを見る」でその試合の結果へ

---htdocs\yacht_ranking.php---
ランキング画面　DBの結果を集計して出してる
ハイスコアTOP10（?npc=1でNPCも入れる）、名前ごとの成績（試合数・1位・勝率・最高・平均）、最近の対戦

---htdocs\yacht_result.php---
リザルト画面　?id=結果番号　1試合の順位と役ごとの点数を出す

---htdocs\yacht_base.css---
全部の画面で使う共通の見た目（色・ボタン・表など）

---sql\yacht.sql---
テーブルを作るSQL　yacht.php開けば自動で作られるので流さなくても大丈夫
yacht_rooms：遊んでる最中の部屋　状態はstateにJSONで全部入れてる　versionは更新ごとに+1
yacht_results：終わった試合　1試合1行　同じ部屋で再戦したら行が増える
yacht_result_players：試合ごとの各プレイヤーの成績　順位・合計・役ごとの点を列で持ってる

```mermaid
erDiagram
    yacht_rooms ||--o{ yacht_results : "終わった試合"
    yacht_results ||--|{ yacht_result_players : "参加者の成績"
    yacht_rooms {
        CHAR code PK "部屋コード"
        JSON state "ゲームの状態"
        INT version "更新回数"
    }
    yacht_results {
        INT id PK
        CHAR room_code FK "部屋コード"
        TINYINT player_count "人数"
        DATETIME finished_at "終わった日時"
    }
    yacht_result_players {
        INT id PK
        INT result_id FK "どの試合か"
        VARCHAR name "名前"
        TINYINT is_npc "NPCなら1"
        TINYINT place "順位"
        INT total "合計"
        INT ones_to_yacht "役ごとの点（12列）"
    }
```

DBの中を見るとき
docker-compose exec mysql mysql -uroot -p yacht_db
SELECT * FROM yacht_results;
SELECT name, place, total FROM yacht_result_players WHERE result_id = 1;

---mysql\Dockerfile---
MySQL8.0　日本語と日本時間の設定

---php\Dockerfile---
PHP8.2+Apache　pdo_mysqlとか入れてる

---php\php.ini---
エラーを画面に出す設定

---php\php_apache2.conf---
Apacheの設定　ログの出力先とか

---storage\sample.txt---
アクセスログのサンプル　ヨットでは使ってない

---working\Dockerfile---
作業用のubuntu　ヨットでは使ってない

---docker-compose.yml---
working・mysql・phpの3つを起動する
docker-compose up -d --build で起動してhttp://localhostを開く

---memo.txt---
授業のメモ
