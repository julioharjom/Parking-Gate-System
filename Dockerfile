# KTM-Gate — image untuk Railway (PHP CLI built-in server, lihat start.sh)
FROM php:8.3-cli

# pdo_sqlite, mbstring, openssl, session, json sudah ada di image resmi.
# pdo_mysql perlu dipasang untuk MySQL Railway.
RUN docker-php-ext-install pdo_mysql \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . /app

# folder runtime harus bisa ditulis
RUN mkdir -p /app/database /app/uploads/dokumentasi /app/uploads/kendaraan \
 && chmod -R 775 /app/database /app/uploads /app/includes

EXPOSE 8080
CMD ["bash", "start.sh"]
