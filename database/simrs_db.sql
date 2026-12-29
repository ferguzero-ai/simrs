CREATE DATABASE IF NOT EXISTS simrs_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE simrs_db;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    role ENUM(
        'admin',
        'pendaftaran',
        'dokter',
        'pasien'
    ) NOT NULL,
    status ENUM('aktif', 'nonaktif') DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE poli (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_poli VARCHAR(10) NOT NULL UNIQUE,
    nama_poli VARCHAR(100) NOT NULL,
    lokasi VARCHAR(100),
    status ENUM('aktif', 'nonaktif') DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE dokter (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    poli_id INT NOT NULL,
    nama_dokter VARCHAR(100) NOT NULL,
    spesialis VARCHAR(100) NOT NULL,
    no_telepon VARCHAR(20),
    status ENUM('aktif', 'nonaktif') DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (poli_id) REFERENCES poli(id)
);