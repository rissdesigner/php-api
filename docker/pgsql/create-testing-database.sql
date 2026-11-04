-- Runs only when the data volume is created for the first time.
SELECT 'CREATE DATABASE php_api_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'php_api_testing')\gexec
