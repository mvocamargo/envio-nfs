-- Roda só na PRIMEIRA subida do MySQL/MariaDB (volume vazio). Para rodar de
-- novo: `make destroy` (apaga os volumes) e `make up`.
--
-- O entrypoint da imagem já criou o usuário "envio" (MYSQL_USER) antes deste
-- script. Aqui ficam os dois bancos do README e o acesso do usuário a eles.
CREATE DATABASE IF NOT EXISTS envio_nfs CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS envio_nfs_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON envio_nfs.* TO 'envio'@'%';
GRANT ALL PRIVILEGES ON envio_nfs_testing.* TO 'envio'@'%';
FLUSH PRIVILEGES;
