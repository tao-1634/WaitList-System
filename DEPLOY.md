# サーバーに載せる手順（さくらのVPS・Ubuntu 24.04）

開発用の `compose.yml` ではなく、本番用の `compose.prod.yml` を使う。
ドメインがない間は「IPアドレス＋自己署名証明書」で動かし、ドメインを取ったら設定を1行変えて正式な証明書に切り替える。

> **認証情報の実値（パスワード、APP_KEY、サーバーのIPアドレスなど）は、このファイルやコミットに書かない。**
> 手順の中の `<サーバーのIP>` のような部分は、自分の値に読み替える。

## 授業（LAMP環境構築・AlmaLinux編）との対応

授業で習ったことと、やっていることは同じ。OSとやり方が少し違うだけ。

| 授業（AlmaLinux・直接インストール） | この手順（Ubuntu・Docker） | 違い |
|---|---|---|
| `sudo dnf update -y` | `sudo apt update` → `sudo apt upgrade -y` | パッケージの管理ツールが違う（Red Hat系は `dnf`、Debian/Ubuntu系は `apt`） |
| `firewall-cmd --permanent --add-service=http` | `sudo ufw allow 80/tcp` | ファイアウォールの道具が違う（firewalld と ufw）。「止めずに、必要なものだけ許可する」考え方は同じ |
| `dnf install httpd`（Apache） | Caddy（`web` コンテナ） | Webサーバーの種類が違う。Caddy はHTTPSの証明書を自動で扱える |
| `dnf install mysql-server` ＋ `mysql_secure_installation` | MySQL（`mysql` コンテナ） | 匿名ユーザーやテスト用DBは最初からなく、rootのパスワードはランダム、外からはつながらない設定にしてある |
| `dnf install php php-mysqlnd` | PHP-FPM（`app` コンテナ） | 授業のPHPは 8.0。Laravel 12 は **8.2以上** が必要なので、コンテナで 8.3 を使う |
| `wp-config.php` にDBの情報を書く | `.env.production` にDBの情報を書く | 役割は同じ。どちらも秘密の値が入るので、人に見せない |
| `/var/www/html` に WordPress を置く | `git clone` でコードを持ってくる | Laravel は `public` フォルダだけを外に見せる（`.env` などが外から見えない） |
| `info.php`（phpinfo）で確認 | **作らない** | phpinfo は、サーバーの中身（バージョン・設定・環境変数）を丸ごと見せてしまう。確認が終わったら必ず消すもの。この手順では最初から作らない |

授業にない手順（SSHを鍵だけにする、スワップ、Docker）は、インターネットに公開するサーバーだから追加している。

## 全体の流れ

1. [先に確認すること](#0-先に確認すること)
2. [コントロールパネルの設定（パケットフィルター）](#1-コントロールパネルの設定パケットフィルター)
3. [最初のログインと更新](#2-最初のログインと更新)
4. [SSHを鍵でのログインだけにする](#3-sshを鍵でのログインだけにする)
5. [ファイアウォール（ufw）](#4-ファイアウォールufw)
6. [スワップ（メモリの予備）を作る](#5-スワップメモリの予備を作る)
7. [Dockerを入れる](#6-dockerを入れる)
8. [コードを持ってくる](#7-コードを持ってくる)
9. [設定ファイル（.env.production）を作る](#8-設定ファイルenvproductionを作る)
10. [起動する](#9-起動する)
11. [ふだんの操作（更新・ログ・バックアップ）](#10-ふだんの操作)
12. [ドメインを取ったら](#11-ドメインを取ったら)
13. [サーバーに入れる人を増やす（メンバーの鍵の作り方）](#12-サーバーに入れる人を増やすメンバーの鍵の作り方)

---

## 0. 先に確認すること

**先生のVPSを使うときは、作業の前に先生に次のことを確認する。** SSHやファイアウォールの設定を変えると、先生がログインできなくなることがあるため。

- サーバーの設定（パッケージのインストール、SSH、ファイアウォール）を変えてよいか
- 先生もこのサーバーにログインするか。する場合、パスワードでログインしているか
  - パスワードでログインしているなら、「3. SSHを鍵でのログインだけにする」の前に、先生の公開鍵も登録する必要がある
- 80番・443番（Webの標準のポート）を使ってよいか

## 1. コントロールパネルの設定（パケットフィルター）

さくらのVPSには、サーバーの外側でポートを止める「パケットフィルター」がある。**サーバーの中のファイアウォールより先に効く、外側の壁**になる。

1. さくらのVPSのコントロールパネルで、対象のサーバーを開く
2. パケットフィルターの設定を開く
3. 許可するのは **SSH（22番）** と **Web（80番・443番）** だけにする

画面の名前や場所は変わることがある。見つからないときは、さくらのVPSのマニュアルで「パケットフィルター」を調べる。

## 2. 最初のログインと更新

コントロールパネルで、ログインするユーザー名（Ubuntuでは `ubuntu` のことが多い）と初期パスワードを確認する。

Windowsの「ターミナル」（または PowerShell）で、サーバーにログインする。

```bash
ssh ubuntu@<サーバーのIP>
```

ログインできたら、パッケージを最新にする。

```bash
sudo apt update
```

```bash
sudo apt upgrade -y
```

「再起動が必要」と出たら、再起動して、もう一度ログインする。

```bash
sudo reboot
```

## 3. SSHを鍵でのログインだけにする

パスワードでのログインを許していると、世界中から総当たりで試される。鍵（自分のPCにだけある秘密の鍵）でしかログインできないようにする。

### 3-1. 自分のPCで鍵を作る（Windows）

**自分のPC**のターミナルで実行する（サーバーではない）。何か聞かれたら、そのままEnterでよい（パスフレーズは付けるとより安全）。

```bash
ssh-keygen -t ed25519
```

`C:\Users\（ユーザー名）\.ssh\` に、`id_ed25519`（秘密鍵：**絶対に人に渡さない**）と `id_ed25519.pub`（公開鍵：サーバーに置く）ができる。

### 3-2. 公開鍵をサーバーに登録する

**自分のPC**の PowerShell で実行する。最後にサーバーのパスワードを聞かれる。

```powershell
type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh ubuntu@<サーバーのIP> "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
```

### 3-3. 鍵でログインできるか確かめる

**新しいウィンドウ**で、もう一度ログインする。パスワードを聞かれずに入れれば成功。

```bash
ssh ubuntu@<サーバーのIP>
```

### 3-4. パスワードでのログインと、root でのログインを止める

> **大事: 今ログインしているウィンドウは、最後まで閉じない。** 設定を間違えてログインできなくなっても、このウィンドウから直せる。

設定ファイルを作る。

```bash
sudo nano /etc/ssh/sshd_config.d/01-hardening.conf
```

次の3行を書いて保存する（nano は `Ctrl + O` → Enter で保存、`Ctrl + X` で閉じる）。

```
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no
```

ファイル名を `01-` で始めるのは理由がある。SSHの設定は、**同じ項目が何度も出てきたら、最初に読んだ値が使われる**。このフォルダのファイルは名前の順に読まれ、クラウドの初期設定（`50-cloud-init.conf` など）がパスワードでのログインを許していることがあるので、それより先に読まれる名前にしている。

書き間違いがないか確かめる（何も出なければOK）。

```bash
sudo sshd -t
```

実際に使われる値を確かめる。`passwordauthentication no` と `permitrootlogin no` が出ればOK。

```bash
sudo sshd -T | grep -Ei '^(passwordauthentication|permitrootlogin)'
```

SSHを再起動する。

```bash
sudo systemctl restart ssh
```

**新しいウィンドウ**で、鍵でログインできることを確かめてから、元のウィンドウを閉じる。

## 4. ファイアウォール（ufw）

サーバーの中のファイアウォール。パケットフィルターと二重にしておく。

```bash
sudo ufw allow OpenSSH
```

```bash
sudo ufw allow 80/tcp
```

```bash
sudo ufw allow 443/tcp
```

```bash
sudo ufw enable
```

```bash
sudo ufw status
```

> **注意: Dockerで外に公開したポートは、ufw を素通りする。**（Dockerが自分でファイアウォールの規則を足すため。Docker公式の説明: https://docs.docker.com/engine/network/packet-filtering-firewalls/ ）
> そのため、この構成では外に公開するのを Caddy の80番・443番だけにして、MySQLとPHPは外に出していない。外側の壁としてパケットフィルターも使う。

## 5. スワップ（メモリの予備）を作る

メモリ2GBあれば普段は足りる見込み（推測）。ただ、Dockerのイメージを作るとき（特に画面のビルド）は一時的にメモリを多く使うので、念のためディスクの一部をメモリの予備（スワップ）にしておく。メモリが足りなくなると、Linuxが動いているプログラム（MySQLなど）を強制的に止めることがあるので、その保険。

すでにスワップがあるか確かめる（`Swap:` の行が 0B なら、ない）。

```bash
free -h
```

ない場合は、2GBのスワップを作る。

```bash
sudo fallocate -l 2G /swapfile
```

```bash
sudo chmod 600 /swapfile
```

```bash
sudo mkswap /swapfile
```

```bash
sudo swapon /swapfile
```

再起動しても使われるように登録する。

```bash
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

## 6. Dockerを入れる

Docker公式の手順（apt リポジトリを使う方法）で入れる。**コマンドは変わることがあるので、公式ページ https://docs.docker.com/engine/install/ubuntu/ と見比べてから実行する。**

Ubuntuの標準リポジトリにある非公式のパッケージ（`docker.io` など）が入っていると、ぶつかる。入っていないことを確かめる（何も出なければよい。初期状態のVPSなら、ふつうは何も出ない）。

```bash
dpkg -l | grep -Ei 'docker|containerd|podman|runc'
```

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
```

Dockerのパッケージを取ってくる場所（リポジトリ）を登録する。今の公式手順は、`docker.sources` というファイルに書く形（deb822形式）。古い記事には1行の `docker.list` に書く形もあるが、両方は作らない（同じ場所が2回登録されて、apt が警告を出す）。

```bash
sudo tee /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}")
Components: stable
Signed-By: /etc/apt/keyrings/docker.asc
EOF
```

書けたか確かめる（`Suites: noble` になっていればよい。noble は Ubuntu 24.04 の呼び名）。

```bash
cat /etc/apt/sources.list.d/docker.sources
```

```bash
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
```

入ったか確かめる。

```bash
sudo docker run --rm hello-world
```

毎回 `sudo` を付けなくて済むように、自分を `docker` グループに入れる。**`docker` グループに入った人は、実質的に管理者（root）と同じことができる**ので、入れるのは管理する人だけにする。

```bash
sudo usermod -aG docker $USER
```

一度ログアウトして、ログインし直すと効く。

## 7. コードを持ってくる

リポジトリは private なので、サーバー専用の「デプロイキー」（このリポジトリを読むことだけができる鍵）を使う。

サーバーで鍵を作る。

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N ""
```

公開鍵を表示して、コピーする。

```bash
cat ~/.ssh/github_deploy.pub
```

GitHubでリポジトリを開き、`Settings` → `Deploy keys` → `Add deploy key` に貼り付ける。**`Allow write access` にはチェックを入れない**（サーバーからは読むだけ）。

GitHubにつなぐときに、この鍵を使うように設定する。

```bash
printf 'Host github.com\n    IdentityFile ~/.ssh/github_deploy\n    IdentitiesOnly yes\n' >> ~/.ssh/config
```

```bash
chmod 600 ~/.ssh/config
```

clone する（初回は「接続してよいか」と聞かれるので `yes`）。

```bash
git clone git@github.com:tao-1634/WaitList-System.git ~/waitlist-system
```

```bash
cd ~/waitlist-system
```

`main` にマージする前は、作業中のブランチに切り替える。

```bash
git checkout feature/claude-ticket-system
```

## 8. 設定ファイル（.env.production）を作る

ひな形をコピーする。

```bash
cp .env.production.example .env.production
```

```bash
chmod 600 .env.production
```

入れる値を作る。表示された値を、次の手順で `.env.production` に貼る。**この値は、チャット・Notion・コミットに貼らない。**

APP_KEY（アプリの暗号化の鍵）

```bash
echo "base64:$(openssl rand -base64 32)"
```

DB_PASSWORD（データベースのパスワード）

```bash
openssl rand -hex 24
```

`.env.production` を開いて、次の項目を埋める。

```bash
nano .env.production
```

| 項目 | 入れる値 |
|---|---|
| `APP_KEY` | 上で作った `base64:...` |
| `APP_URL` | `https://<サーバーのIP>` |
| `DB_PASSWORD` | 上で作ったランダムな値 |
| `SERVER_IP` | サーバーのIPアドレス |
| `TICKET_RECEPTION_ALWAYS_OPEN` | テスト中は `true`。学園祭当日は **`false`** |

## 9. 起動する

イメージを作って起動する。初回は数分〜十数分かかる。

```bash
docker/prod/compose.sh up -d --build
```

起動の様子を見る。`ready to handle connections`（PHP-FPMの準備完了）が出ればOK。`Ctrl + C` で見るのをやめる（コンテナは止まらない）。

```bash
docker/prod/compose.sh logs -f app
```

スタッフのアカウントを作る（ニックネームと、12文字以上のパスワードを聞かれる）。

```bash
docker/prod/compose.sh exec app php artisan staff:create
```

ブラウザで `https://<サーバーのIP>` を開く。自己署名証明書なので警告が出るが、テストなので進む（Chrome: `詳細設定` → `アクセスする`、Safari: `詳細を表示` → `このWebサイトを閲覧`）。

メモリの使い方を確かめる。

```bash
free -h
```

```bash
docker stats --no-stream
```

## 10. ふだんの操作

| やりたいこと | コマンド |
|---|---|
| 最新のコードにする | `git pull` のあと `docker/prod/compose.sh up -d --build` |
| ログを見る | `docker/prod/compose.sh logs -f app`（Webサーバーは `web`、DBは `mysql`） |
| 状態を見る | `docker/prod/compose.sh ps` |
| 止める | `docker/prod/compose.sh down`（データは消えない） |
| `.env.production` を変えたあと | `docker/prod/compose.sh up -d --force-recreate app` |

テーブルの追加（マイグレーション）は、`app` が起動するたびに自動で行われる。

### データのバックアップ

```bash
docker/prod/compose.sh exec mysql sh -c 'exec mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' > backup-$(date +%Y%m%d-%H%M).sql
```

**バックアップには、パスワードのハッシュや会員証QRの文字列が入っている。** コミットしない・人に渡さない・チャットに貼らない。

### 全部消してやり直す（テストのデータを消す）

**データベースの中身がすべて消える。** 学園祭が始まってからは実行しない。

```bash
docker/prod/compose.sh down -v
```

## 11. ドメインを取ったら

1. ドメインのDNSで、AレコードをサーバーのIPアドレスに向ける（反映に時間がかかることがある）
2. `.env.production` を変える

| 項目 | 値 |
|---|---|
| `CADDY_MODE` | `domain` |
| `DOMAIN` | 取ったドメイン（例: `waitlist.example.com`） |
| `APP_URL` | `https://` ＋ ドメイン |

3. 作り直す。Caddy が Let's Encrypt から正式な証明書を自動で取る。

```bash
docker/prod/compose.sh up -d --force-recreate
```

4. `https://ドメイン` を開いて、警告が出なければ成功。証明書の更新も Caddy が自動でやる。

## 12. サーバーに入れる人を増やす（メンバーの鍵の作り方）

このサーバーは、SSHでは**鍵でしかログインできない**（パスワードでは入れない）。新しく入る人は、自分の鍵を作って、**公開鍵だけ**を管理する人に送る。

### 12-1. 入りたい人がやること（自分のPCで）

**① 鍵を作る**

Windowsは PowerShell、Macは「ターミナル」で実行する（サーバーではなく、自分のPC）。

```bash
ssh-keygen -t ed25519
```

- `Enter file in which to save the key` → そのまま Enter（初期の場所に保存）
- `Enter passphrase` → 鍵を使うときのパスワード（パスフレーズ）。付けるとより安全。付けないならそのまま Enter
- すでに鍵がある（`Overwrite (y/n)?` と聞かれた）ときは **`n`**。上書きすると、その鍵で入っていた別のサーバーに入れなくなる。今ある鍵をそのまま使えばよい

できるファイル（Windowsなら `C:\Users\（ユーザー名）\.ssh\`、Macなら `~/.ssh/`）:

| ファイル | 中身 | 扱い |
|---|---|---|
| `id_ed25519` | **秘密鍵** | **絶対に人に渡さない・どこにも貼らない・コミットしない** |
| `id_ed25519.pub` | 公開鍵 | 管理する人に送る。見られても大丈夫 |

**② 公開鍵を表示して、管理する人に送る**

Windows（PowerShell）:

```powershell
type $env:USERPROFILE\.ssh\id_ed25519.pub
```

Mac:

```bash
cat ~/.ssh/id_ed25519.pub
```

`ssh-ed25519 AAAA... ユーザー名@PCの名前` という**1行をまるごと**コピーして、チームのチャットなどで送る。公開鍵は、送る途中で見られても問題ない（公開鍵から秘密鍵は作れない）。

**③ 登録してもらったら、つないでみる**

```bash
ssh ubuntu@<サーバーのIP>
```

- 初めてつなぐときは `Are you sure you want to continue connecting` と聞かれる。表示される `SHA256:...`（サーバーの指紋）が、管理する人に教えてもらった値と同じなら `yes`。違ったら `no` にして、管理する人に知らせる（途中でなりすまされているおそれがある）
- パスワードを聞かれずに入れたら成功（パスフレーズを付けた人は、パスフレーズを聞かれる）

Tera Term を使う場合: `ファイル` → `新しい接続` → ホストにIP、サービスは SSH → 「SSH認証」の画面で、ユーザー名 `ubuntu`、「RSA/DSA/ECDSA/ED25519鍵を使う」を選び、「秘密鍵」で `id_ed25519`（`.pub` が付いていない方）を選ぶ。ファイルが見えないときは、ファイルの種類を「すべてのファイル」にする。

### 12-2. 管理する人がやること（サーバーで）

送ってもらった1行を登録する。**`>>`（追加）を必ず2つ書く。** `>` が1つだと、ファイルが上書きされて、今までの人の鍵が全部消える。

```bash
echo 'ssh-ed25519 AAAA...（送ってもらった1行）' >> ~/.ssh/authorized_keys
```

登録されている鍵の一覧を見る（1行が1人）。

```bash
cat ~/.ssh/authorized_keys
```

サーバーの指紋（入る人に教える値。公開してよい値）を表示する。

```bash
ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub
```

**入れなくしたい人（抜けたメンバー・PCをなくした人）がいるとき**は、`nano ~/.ssh/authorized_keys` で、その人の行を消して保存する。

> **注意:** 全員が同じ `ubuntu` ユーザーで入るので、入れる人は全員 `sudo`（管理者の操作）ができる。鍵を登録するのは、サーバーの作業をする人だけにする。
>
> **全員が入れなくなったとき:** さくらのVPSのコントロールパネルの「コンソール」からは、SSHを通らないので `ubuntu` のパスワードで入れる。そこから鍵を登録し直す。

## 本番（学園祭当日）の前に確認すること

- [ ] `APP_DEBUG=false`
- [ ] `TICKET_RECEPTION_ALWAYS_OPEN=false`、受付時間（`config/ticket.php`）が当日の時刻になっている
- [ ] `TRUSTED_PROXIES` を書いていない
- [ ] テストのデータを消した（`down -v` してから起動し直し、`staff:create` をやり直す）
- [ ] スタッフのパスワードは12文字以上で、ほかのサービスと使い回していない
- [ ] SSHはパスワードでログインできない（`sudo sshd -T` で確認）
- [ ] バックアップの取り方を、チームの誰かが試した
