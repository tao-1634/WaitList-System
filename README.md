# 整理券発行（予約）システム

2026年度 学園祭「ダーツ＆ビリヤード店」の整理券Web予約システム。

- 開催日: 2026-12-18（金）・19（土）
- 構成: Laravel（授業と同じバージョン: `ここに記入`）＋ MySQL
- 設計書: Notionの「学園祭 / 【外部設計書】整理券発行（予約）システム」が原本。このリポジトリには設計書を置かない。

## 最初にやること（全員）

1. [GitHub Desktop](https://desktop.github.com/) をインストールして、GitHubアカウントでサインインする。
2. GitHub Desktopの `File > Clone repository` でこのリポジトリを手元にコピー（clone）する。
3. [CONTRIBUTING.md](CONTRIBUTING.md) を読む。

## ローカル環境の立ち上げ

授業の環境（PHP、Composer、MySQL）が入っている前提。cloneしたフォルダでターミナルを開いて、上から順に実行する。

```bash
composer install
```

```bash
cp .env.example .env
```

```bash
php artisan key:generate
```

`.env` を開いて、`DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` を自分の手元のMySQLに合わせる。そのあと:

```bash
php artisan migrate
```

```bash
php artisan serve
```

ブラウザで http://localhost:8000 を開いて表示されればOK。

## 絶対に守ること

- `.env` はコミットしない（DBのパスワードやアプリの鍵が入っている）。`.gitignore` で除外済み。
- パスワード、APIキー、サーバーのログイン情報を、コード・README・Issue・PRに書かない。共有が必要なときはリーダーに直接聞く。
- `main` に直接pushしない。必ずブランチを作ってPull Request（PR）を出す。
