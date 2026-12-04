FROM php:8.3-cli
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY . /app
RUN mkdir -p /app/database /app/uploads/dokumentasi /app/uploads/kendaraan
EXPOSE 8080
CMD ["bash", "start.sh"]
