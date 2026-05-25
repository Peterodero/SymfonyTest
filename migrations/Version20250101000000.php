<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20250101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create all AfyaBridge tables';
    }

    public function up(Schema $schema): void
    {
        // Users table
        $this->addSql(<<<SQL
            CREATE TABLE users (
                id VARCHAR(36) PRIMARY KEY,
                email VARCHAR(255) UNIQUE NOT NULL,
                phone_number VARCHAR(20),
                full_name VARCHAR(255),
                date_of_birth DATE,
                gender VARCHAR(10),
                blood_type VARCHAR(5),
                bio TEXT,
                profile_image_url VARCHAR(500),
                role VARCHAR(20) NOT NULL DEFAULT 'patient',
                specialty VARCHAR(100),
                address VARCHAR(255),
                is_active BOOLEAN DEFAULT true,
                password_hash VARCHAR(255) NOT NULL,
                two_fa_enabled BOOLEAN DEFAULT false,
                data_sharing_enabled BOOLEAN DEFAULT false,
                last_login DATETIME,
                last_password_change DATETIME,
                allergies JSON,
                conditions JSON,
                emergency_contacts JSON,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX (email),
                INDEX (phone_number),
                INDEX (role)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Appointments table
        $this->addSql(<<<SQL
            CREATE TABLE appointments (
                id VARCHAR(36) PRIMARY KEY,
                doctor_id VARCHAR(36) NOT NULL,
                patient_id VARCHAR(36) NOT NULL,
                date DATE NOT NULL,
                time TIME NOT NULL,
                duration INT DEFAULT 30,
                type VARCHAR(20) DEFAULT 'in_person',
                reason TEXT,
                priority VARCHAR(20) DEFAULT 'normal',
                status VARCHAR(20) DEFAULT 'pending',
                charges DECIMAL(10, 2),
                meeting_url VARCHAR(500),
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (doctor_id) REFERENCES users(id),
                FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (patient_id),
                INDEX (doctor_id),
                INDEX (status),
                INDEX (date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Consultations table
        $this->addSql(<<<SQL
            CREATE TABLE consultations (
                id VARCHAR(36) PRIMARY KEY,
                patient_id VARCHAR(36) NOT NULL,
                doctor_id VARCHAR(36) NOT NULL,
                appointment_id VARCHAR(36),
                status VARCHAR(20) DEFAULT 'pending',
                meeting_url VARCHAR(500),
                start_time DATETIME,
                end_time DATETIME,
                symptoms JSON,
                controls JSON,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (doctor_id) REFERENCES users(id),
                FOREIGN KEY (appointment_id) REFERENCES appointments(id),
                INDEX (patient_id),
                INDEX (doctor_id),
                INDEX (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Messages table
        $this->addSql(<<<SQL
            CREATE TABLE messages (
                id VARCHAR(36) PRIMARY KEY,
                sender_id VARCHAR(36) NOT NULL,
                receiver_id VARCHAR(36) NOT NULL,
                patient_id VARCHAR(36) NOT NULL,
                doctor_id VARCHAR(36) NOT NULL,
                consultation_id VARCHAR(36),
                content TEXT,
                message_type VARCHAR(20) DEFAULT 'text',
                file_url VARCHAR(500),
                is_read BOOLEAN DEFAULT false,
                read_at DATETIME,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (doctor_id) REFERENCES users(id),
                FOREIGN KEY (consultation_id) REFERENCES consultations(id),
                INDEX (patient_id),
                INDEX (doctor_id),
                INDEX (is_read),
                INDEX (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Medical Records table
        $this->addSql(<<<SQL
            CREATE TABLE medical_records (
                id VARCHAR(36) PRIMARY KEY,
                user_id VARCHAR(36) NOT NULL,
                type VARCHAR(50) NOT NULL,
                title VARCHAR(255) NOT NULL,
                facility VARCHAR(255),
                doctor_name VARCHAR(255),
                diagnosis TEXT,
                notes TEXT,
                file_url VARCHAR(500),
                record_date DATE NOT NULL,
                is_private BOOLEAN DEFAULT false,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (user_id),
                INDEX (record_date),
                INDEX (type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Vitals table
        $this->addSql(<<<SQL
            CREATE TABLE vitals (
                id VARCHAR(36) PRIMARY KEY,
                patient_id VARCHAR(36) NOT NULL,
                heart_rate INT,
                blood_pressure_systolic INT,
                blood_pressure_diastolic INT,
                blood_glucose DECIMAL(5, 2),
                temperature DECIMAL(4, 1),
                oxygen_saturation DECIMAL(4, 1),
                weight DECIMAL(5, 2),
                height DECIMAL(5, 2),
                recorded_at DATETIME NOT NULL,
                FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (patient_id),
                INDEX (recorded_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // OTP Verifications table
        $this->addSql(<<<SQL
            CREATE TABLE otp_verifications (
                id VARCHAR(36) PRIMARY KEY,
                phone VARCHAR(20),
                email VARCHAR(255),
                otp_code VARCHAR(6) NOT NULL,
                purpose VARCHAR(30) NOT NULL,
                is_used BOOLEAN DEFAULT false,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX (phone),
                INDEX (email),
                INDEX (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Refresh Tokens table
        $this->addSql(<<<SQL
            CREATE TABLE refresh_tokens (
                id VARCHAR(36) PRIMARY KEY,
                user_id VARCHAR(36) NOT NULL,
                token TEXT UNIQUE NOT NULL,
                expires_at DATETIME NOT NULL,
                ip_address VARCHAR(45),
                user_agent TEXT,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (user_id),
                INDEX (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Wallets table
        $this->addSql(<<<SQL
            CREATE TABLE wallets (
                id VARCHAR(36) PRIMARY KEY,
                user_id VARCHAR(36) UNIQUE NOT NULL,
                balance DECIMAL(15, 2) DEFAULT 0.00,
                currency VARCHAR(5) DEFAULT 'KES',
                is_active BOOLEAN DEFAULT true,
                payout_method VARCHAR(20),
                payout_account VARCHAR(100),
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Transactions table
        $this->addSql(<<<SQL
            CREATE TABLE transactions (
                id VARCHAR(36) PRIMARY KEY,
                wallet_id VARCHAR(36) NOT NULL,
                user_id VARCHAR(36) NOT NULL,
                amount DECIMAL(15, 2) NOT NULL,
                type VARCHAR(10) NOT NULL,
                category VARCHAR(50),
                status VARCHAR(20) DEFAULT 'pending',
                reference_id VARCHAR(36),
                reference_type VARCHAR(50),
                mpesa_ref VARCHAR(50),
                payment_method VARCHAR(30),
                balance_after DECIMAL(15, 2),
                description TEXT,
                transacted_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (wallet_id) REFERENCES wallets(id),
                FOREIGN KEY (user_id) REFERENCES users(id),
                INDEX (user_id),
                INDEX (wallet_id),
                INDEX (status),
                INDEX (transacted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Pharmacies table
        $this->addSql(<<<SQL
            CREATE TABLE pharmacies (
                id VARCHAR(36) PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                address_line1 VARCHAR(255),
                address_line2 VARCHAR(255),
                county VARCHAR(100),
                phone VARCHAR(20),
                gps_lat DECIMAL(10, 8),
                gps_lng DECIMAL(11, 8),
                is_active BOOLEAN DEFAULT true,
                is_24hr BOOLEAN DEFAULT false,
                created_at DATETIME NOT NULL,
                INDEX (is_active),
                INDEX (gps_lat, gps_lng)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Symptom Sessions table
        $this->addSql(<<<SQL
            CREATE TABLE symptom_sessions (
                id VARCHAR(36) PRIMARY KEY,
                user_id VARCHAR(36) NOT NULL,
                status VARCHAR(20) DEFAULT 'active',
                title VARCHAR(255),
                disclaimer_accepted BOOLEAN DEFAULT false,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (user_id),
                INDEX (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // Symptom Messages table
        $this->addSql(<<<SQL
            CREATE TABLE symptom_messages (
                id VARCHAR(36) PRIMARY KEY,
                session_id VARCHAR(36) NOT NULL,
                sender VARCHAR(10) NOT NULL,
                message TEXT NOT NULL,
                suggested_actions JSON,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (session_id) REFERENCES symptom_sessions(id) ON DELETE CASCADE,
                INDEX (session_id),
                INDEX (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        // OTP Verifications table
        $this->addSql(<<<SQL
            CREATE TABLE notifications (
                id VARCHAR(36) PRIMARY KEY,
                user_id VARCHAR(36) NOT NULL,
                title VARCHAR(255) NOT NULL,
                message TEXT,
                type VARCHAR(50),
                is_read BOOLEAN DEFAULT false,
                read_at DATETIME,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                INDEX (user_id),
                INDEX (is_read),
                INDEX (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS notifications');
        $this->addSql('DROP TABLE IF EXISTS symptom_messages');
        $this->addSql('DROP TABLE IF EXISTS symptom_sessions');
        $this->addSql('DROP TABLE IF EXISTS pharmacies');
        $this->addSql('DROP TABLE IF EXISTS transactions');
        $this->addSql('DROP TABLE IF EXISTS wallets');
        $this->addSql('DROP TABLE IF EXISTS refresh_tokens');
        $this->addSql('DROP TABLE IF EXISTS otp_verifications');
        $this->addSql('DROP TABLE IF EXISTS vitals');
        $this->addSql('DROP TABLE IF EXISTS medical_records');
        $this->addSql('DROP TABLE IF EXISTS messages');
        $this->addSql('DROP TABLE IF EXISTS consultations');
        $this->addSql('DROP TABLE IF EXISTS appointments');
        $this->addSql('DROP TABLE IF EXISTS users');
    }
}
