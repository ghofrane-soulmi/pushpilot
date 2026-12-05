# Preparing a server for Pushpilot

Pushpilot deploys over SSH. It **checks** what a server has but never installs
software on it, so prepare each server once with the steps below. They assume
Ubuntu 22.04 or 24.04; adapt package names for other distributions.

## 1. Install PHP, Composer, Git, Nginx (and Node if you build assets)

```bash
sudo apt update
sudo apt install -y git unzip nginx \
    php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
    php8.3-bcmath php8.3-intl php8.3-pgsql php8.3-mysql

# Composer: https://getcomposer.org/download/
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Only if the project builds front-end assets (npm ci && npm run build):
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
```

In Pushpilot, **Check requirements** on the server page confirms everything is
found and detects the PHP-FPM service name (for example `php8.3-fpm`).

## 2. Create a deploy user

Pushpilot connects as an ordinary user, never as root.

```bash
sudo adduser --disabled-password --gecos "" deployer
sudo mkdir -p /var/www/my-app
sudo chown deployer:deployer /var/www/my-app
```

Add the server in Pushpilot with user `deployer`, then run the **command shown
on the server page** as that user. It appends Pushpilot's public key to
`~/.ssh/authorized_keys`:

```bash
sudo -u deployer -i
# paste the command from Pushpilot here
```

Click **Test connection**: it should say *Connected as deployer*.

## 3. Allow exactly one command with sudo

After switching releases, Pushpilot reloads PHP-FPM so OPcache serves the new
code. That is the only thing it needs root for. Allow just that command:

```bash
echo 'deployer ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm' \
    | sudo tee /etc/sudoers.d/pushpilot
sudo chmod 440 /etc/sudoers.d/pushpilot
sudo visudo -cf /etc/sudoers.d/pushpilot
```

Use your PHP version in the service name. If you leave the PHP-FPM service
empty in the project settings, Pushpilot skips the reload and needs no sudo.

## 4. Point Nginx at `current/public`

Each deployment builds a new directory under `releases/` and then atomically
switches the `current` symlink to it. Nginx serves whatever `current` points to:

```nginx
server {
    listen 80;
    server_name my-app.example.com;

    root /var/www/my-app/current/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        # Resolve the symlink per request, so a switch is picked up immediately.
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

`$realpath_root` matters: without it PHP-FPM may keep running files from the
previous release after a switch.

## 5. Create the project in Pushpilot

1. **Projects → New project**: repository (SSH URL), branch, server, and the
   deploy path (`/var/www/my-app`).
2. Add the **deploy key** to the repository: GitHub → Settings → Deploy keys,
   read-only.
3. Fill in the **Environment** (`APP_KEY`, database credentials...).
4. Click **Initialize**: it creates `releases/` and `shared/`, installs the
   deploy key and checks the repository is readable.
5. Click **Deploy now**, or set up **Deploy on push** with the webhook.

## Layout on the server

```
/var/www/my-app/
├── current -> releases/20261204090000   # live release (Nginx root: current/public)
├── releases/
│   ├── 20261204090000/
│   └── 20261203120000/                  # kept for one-click rollback
└── shared/
    ├── .env                             # written by Pushpilot, mode 640
    └── storage/
```
