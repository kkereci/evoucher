
# IdentiTek E-Voucher System

IdentiTek E-Voucher System is a web-based application for purchasing and managing e-vouchers. This project allows users to buy e-vouchers, receive them via email with a barcode, and manage vouchers through an admin dashboard.

## Features

### User Features
- Purchase e-vouchers online.
- Receive e-vouchers via email with a PDF attachment and barcode.
- Multi-language support (English and Albanian).
- Responsive design for desktop and mobile devices.

### Admin Features
- Manage and view vouchers with status (sold/available).
- Upload vouchers via CSV files.
- Resend e-vouchers to users manually.
- Filter vouchers by serial number, user email, and status.

## Installation

### Prerequisites
- PHP 8.x
- Composer
- MySQL
- Node.js & NPM
- Laravel 11.x

### Steps
1. Clone the repository:

2. Navigate to the project directory:
   ```bash
   cd e-voucher-system
   ```
3. Install dependencies:
   ```bash
   composer install
   npm install && npm run build
   ```
4. Create a `.env` file:
   ```bash
   cp .env.example .env
   ```
5. Configure your `.env` file with the following:
   - Database credentials
   - Mail configuration
   - App settings

6. Generate an application key:
   ```bash
   php artisan key:generate
   ```
7. Run migrations and seed the database:
   ```bash
   php artisan migrate --seed
   ```
8. Serve the application:
   ```bash
   php artisan serve
   ```

## Usage

### User
1. Navigate to the homepage.
2. Select the desired voucher type and fill in the required details.
3. Confirm your purchase to receive the voucher via email.

### Admin
1. Log in with admin credentials.
2. Navigate to the dashboard to manage vouchers.
3. Use filters to search or resend vouchers to users.

## Technologies Used
- **Backend**: Laravel 11.x
- **Frontend**: Blade templates, Bootstrap
- **Database**: MySQL
- **PDF Generation**: DomPDF
- **Barcode Generation**: milon/barcode
- **Mailing**: Laravel Mail

## Multi-Language Support
This application supports English and Albanian. Translations are managed in the `lang` directory.

## Contribution
Contributions are welcome! Please submit a pull request or open an issue.


**Prerequisites, Schema, and Flowchart for E-Voucher System**

### **Prerequisites**
1. **Infrastructure Requirements:**
    - A secure Laravel 11 application environment.
    - Database (e.g., MySQL) set up with appropriate tables and relationships.
    - Credins PHP class integrated securely into the Laravel project.

2. **Security Measures:**
    - SSL certificates for data encryption.
    - Input validation and sanitization for forms.
    - Logging mechanisms to capture errors, warnings, and transaction details.
    - Access control to ensure only authorized operators access the system.

3. **Operational Requirements:**
    - Unique voucher generation logic (e.g., UUID).
    - Operators trained to verify and input unique voucher identifiers.
    - Error recovery protocol to ensure smooth customer service during failures.

4. **Testing and Debugging:**
    - Stress testing for concurrent voucher issuance.
    - Debugging tools and logs to monitor the system in real time.
    - Fail-safe mechanisms to prevent fraud and errors in voucher issuance.

### **Schema**
#### **Database Tables**
1. **Customers**
    - `id` (Primary Key)
    - `name`
    - `email`
    - `phone`

2. **Vouchers**
    - `id` (Primary Key)
    - `unique_identifier` (Unique, hashed)
    - `customer_id` (Foreign Key referencing `Customers.id`)
    - `status` (e.g., "issued", "redeemed")
    - `created_at`
    - `updated_at`

3. **Logs**
    - `id` (Primary Key)
    - `type` (e.g., "error", "info", "debug")
    - `message`
    - `timestamp`

4. **Transactions**
    - `id` (Primary Key)
    - `voucher_id` (Foreign Key referencing `Vouchers.id`)
    - `status` (e.g., "successful", "failed")
    - `created_at`

5. **History**
    - `id` (Primary Key)
    - `table_name` (e.g., "Vouchers", "Customers")
    - `record_id` (ID of the record being updated)
    - `field_name` (Field that was updated)
    - `old_value` (Previous value of the field)
    - `new_value` (New value of the field)
    - `updated_by` (User who made the update)
    - `timestamp`

### **Flowchart**
#### **Process Flow**

1. **Customer Purchases Voucher:**
    - Customer visits the website.
    - Selects a voucher and proceeds to payment.
    - Payment is processed via integrated payment gateway.
    - A unique identifier is generated and stored in the database.
    - Customer receives the unique identifier via email/SMS.

2. **Voucher Redemption at Office:**
    - Customer visits the office with the unique identifier.
    - Operator inputs the unique identifier into the system.
    - System verifies the identifier:
        - **Valid:** The voucher is marked as "redeemed" and the real voucher is issued.
        - **Invalid:** An error is displayed, and the process is logged for investigation.

3. **Logging and Error Handling:**
    - All transactions and errors are logged with timestamps.
    - System administrators are alerted for critical errors.

4. **Update Logging:**
    - Any updates to records in the system are logged in the **History** table.
    - Each log entry captures the table, record, fields updated, old and new values, user performing the update, and timestamp.

### **Flowchart Representation**
#### **Key Nodes**
1. **Customer Action:**
    - Visit Website
    - Select Voucher
    - Make Payment
    - Receive Unique Identifier

2. **System Validation:**
    - Accept Input from Operator
    - Check Database for Matching Identifier
    - Update Status to Redeemed or Log Error

3. **Operator Action:**
    - Input Identifier
    - Retrieve Real Voucher
    - Issue to Customer

The system is designed for scalability, security, and traceability to ensure reliable and fraud-resistant voucher management.

