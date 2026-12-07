server {
    server_name codefanz.com;
    client_max_body_size 64M;

    location ^~ /_phpmyadmin/ {
        auth_basic "Restricted";
        auth_basic_user_file /etc/nginx/.pma_htpasswd;
        alias /usr/share/phpmyadmin/;
        index index.php;
        location ~ ^/_phpmyadmin/(.+\.php)$ {
            alias /usr/share/phpmyadmin/$1;
            include fastcgi_params;
            fastcgi_param SCRIPT_FILENAME /usr/share/phpmyadmin/$1;
            fastcgi_pass unix:/run/php/php-fpm.sock;
        }
    }
    location = /_phpmyadmin { return 301 /_phpmyadmin/; }
    root /var/www/codefanz-plus/public;
    index index.php;
    charset utf-8;
    server_tokens off;
    if ($request_method ~ ^(GET|HEAD)$) { rewrite ^/(.+)/$ /$1 permanent; }
    location ~ /\.(?!well-known/) { access_log off; log_not_found off; return 404; }
    location ~* \.(?:env|log|sql|sqlite|gz|tgz|zip|bak|old|orig|sh|ini|conf|lock|md|yml|yaml|dist)$ { return 404; }
    location ^~ /build/ {
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        add_header X-Content-Type-Options "nosniff" always;
        access_log off; try_files $uri =404;
    }
    location ^~ /storage/ {
        location ^~ /storage/media/ {
            add_header Cache-Control "public, max-age=2592000, immutable" always;
            add_header X-Content-Type-Options "nosniff" always;
            access_log off; try_files $uri =404;
        }
        return 404;
    }
    location = /favicon.ico { access_log off; log_not_found off; try_files $uri =204; }
    # AI actions can take minutes on the local model (Ollama on this server's CPU).
    location ~ ^/((en|ar)/assistant/sessions/[^/]+/messages|admin/ai-studio/generations|admin/prompts/[0-9]+/test|admin/seo/issues/[0-9]+/ai-fix)$ {
        fastcgi_pass unix:/run/php/php-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_param HTTP_PROXY "";
        fastcgi_read_timeout 320s;
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
        fastcgi_hide_header X-Powered-By;
        fastcgi_hide_header Strict-Transport-Security;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    }
    location / { try_files $uri /index.php?$query_string; }
    location = /index.php {
        limit_req zone=cf_login burst=10 nodelay;
        limit_req zone=cf_webhook burst=60 nodelay;
        limit_req zone=cf_mcp burst=30 nodelay;
        fastcgi_pass unix:/run/php/php-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_param HTTP_PROXY "";
        fastcgi_read_timeout 60s;
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
        fastcgi_hide_header X-Powered-By;
        fastcgi_hide_header Strict-Transport-Security;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    }
    location ~ \.php$ { return 404; }

    listen [::]:443 ssl ipv6only=on; # managed by Certbot
    listen 443 ssl; # managed by Certbot
    ssl_certificate /etc/letsencrypt/live/codefanz.com/fullchain.pem; # managed by Certbot
    ssl_certificate_key /etc/letsencrypt/live/codefanz.com/privkey.pem; # managed by Certbot
    include /etc/letsencrypt/options-ssl-nginx.conf; # managed by Certbot
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem; # managed by Certbot


}
server {
    if ($host = codefanz.com) {
        return 301 https://$host$request_uri;
    } # managed by Certbot


    listen 80;
    listen [::]:80;
    server_name codefanz.com;
    return 404; # managed by Certbot


}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name www.codefanz.com;
    ssl_certificate /etc/letsencrypt/live/codefanz.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/codefanz.com/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;
    return 301 https://codefanz.com$request_uri;
}
server {
    listen 80;
    listen [::]:80;
    server_name www.codefanz.com;
    return 301 https://codefanz.com$request_uri;
}
