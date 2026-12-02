# freellmapi.codefanz.com -> FreeLLMAPI on 127.0.0.1:3001. Public: the dashboard is protected by its own login,
# /v1 by API keys. The app on this server keeps using http://127.0.0.1:3001/v1.
server {
    listen 80;
    listen [::]:80;
    server_name freellmapi.codefanz.com;
    location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; default_type text/plain; }
    location / { return 301 https://$host$request_uri; }
}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name freellmapi.codefanz.com;
    ssl_certificate /etc/letsencrypt/live/freellmapi.codefanz.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/freellmapi.codefanz.com/privkey.pem;
    client_max_body_size 16m;
    add_header X-Content-Type-Options nosniff always;
    add_header Strict-Transport-Security "max-age=31536000" always;
    location / {
        proxy_pass http://127.0.0.1:3001;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 300s;
        proxy_buffering off;
    }
}
