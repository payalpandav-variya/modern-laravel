release: php artisan migrate --force
web: heroku-php-apache2 public/
worker: php artisan queue:work redis --sleep=3 --tries=1

