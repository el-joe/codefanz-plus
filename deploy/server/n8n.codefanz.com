# n8n.codefanz.com -> n8n on 127.0.0.1:5700. Editor is restricted to localhost (use an SSH tunnel, or add "allow <your-ip>;").
# /webhook/ stays public (HMAC/header-auth protected inside the workflows). TLS is self-signed until DNS points here (see summary).
server {
    if ($host = n8n.codefanz.com) {
        return 301 https://$host$request_uri;
    } # managed by Certbot


    listen 80;
    listen [::]:80;
    server_name n8n.codefanz.com;
    location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; default_type text/plain; }
    location / { return 301 https://$host$request_uri; }


}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name n8n.codefanz.com;
    ssl_certificate /etc/letsencrypt/live/codefanz.com/fullchain.pem; # managed by Certbot
    ssl_certificate_key /etc/letsencrypt/live/codefanz.com/privkey.pem; # managed by Certbot
    client_max_body_size 16m;
    add_header X-Content-Type-Options nosniff always;
    add_header Strict-Transport-Security "max-age=31536000" always;
    location /webhook/ { proxy_pass http://127.0.0.1:5700; proxy_http_version 1.1; proxy_set_header Host $host; proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for; proxy_set_header X-Forwarded-Proto $scheme; }
    location = /healthz { proxy_pass http://127.0.0.1:5700; }
    location / {
        allow 127.0.0.1;
        allow ::1;
        deny all;
        proxy_pass http://127.0.0.1:5700;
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
