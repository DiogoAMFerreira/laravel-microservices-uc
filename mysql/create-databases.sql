-- One database per service. The monolith's is created by MYSQL_DATABASE.
-- MySQL runs this only when its volume is empty. For an existing volume, see
-- "Database storage" in the README.
CREATE DATABASE IF NOT EXISTS email;
