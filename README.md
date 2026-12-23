# vzev.be

Static website for www.vzev.be (single `index.html`).

## Deploy

A push to `main` is deployed automatically via Plesk Git (GitHub webhook)
to the document root of vzev.be. Files outside the repo (`.well-known`, `cgi-bin`)
are managed by Plesk and left untouched.

## Contact form

`kontakt.php` validates the request, sends it by mail to contact@vzev.be and hands it
to the admin portal as a file outside the webroot. No third-party service is involved.

## Security headers

Set in `.htaccess`. The Content-Security-Policy only allows scripts from our own server,
so inline `<script>` blocks and `onclick` attributes do not run: put JavaScript in `site.js`.
