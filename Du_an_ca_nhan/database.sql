
/* =====================================================
DATABASE: WAREHOUSE MANAGEMENT
DBMS: MICROSOFT SQL SERVER
===================================================== */

-- 1. TAO DATABASE
IF DB_ID(N'warehouse_management') IS NULL
BEGIN
    CREATE DATABASE warehouse_management;
END;
GO

USE warehouse_management;
GO

/* =====================================================
2. XOA CAC BANG CU NEU DA TON TAI
Xoa bang con truoc, bang cha sau
===================================================== */

DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS stocktakes;
DROP TABLE IF EXISTS issue_details;
DROP TABLE IF EXISTS issues;
DROP TABLE IF EXISTS receipt_details;
DROP TABLE IF EXISTS receipts;
DROP TABLE IF EXISTS inventory;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS warehouses;
DROP TABLE IF EXISTS users;
GO

/* =====================================================
3. BANG USERS
===================================================== */

CREATE TABLE users (
    user_id INT IDENTITY(1,1) PRIMARY KEY,
    username NVARCHAR(50) NOT NULL UNIQUE,
    password NVARCHAR(255) NOT NULL,
    full_name NVARCHAR(150) NOT NULL,
    role NVARCHAR(20) NOT NULL DEFAULT N'STAFF',
    status BIT NOT NULL DEFAULT 1,
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT CK_users_role
        CHECK (role IN (N'ADMIN', N'STAFF'))
);
GO

/* =====================================================
4. BANG CATEGORIES
===================================================== */

CREATE TABLE categories (
    category_id INT IDENTITY(1,1) PRIMARY KEY,
    category_name NVARCHAR(150) NOT NULL UNIQUE
);
GO

/* =====================================================
5. BANG SUPPLIERS
===================================================== */

CREATE TABLE suppliers (
    supplier_id INT IDENTITY(1,1) PRIMARY KEY,
    supplier_name NVARCHAR(180) NOT NULL,
    phone NVARCHAR(30),
    email NVARCHAR(120),
    address NVARCHAR(255)
);
GO

/* =====================================================
6. BANG CUSTOMERS
===================================================== */

CREATE TABLE customers (
    customer_id INT IDENTITY(1,1) PRIMARY KEY,
    customer_name NVARCHAR(180) NOT NULL,
    phone NVARCHAR(30),
    email NVARCHAR(120),
    address NVARCHAR(255)
);
GO

/* =====================================================
7. BANG WAREHOUSES
===================================================== */

CREATE TABLE warehouses (
    warehouse_id INT IDENTITY(1,1) PRIMARY KEY,
    warehouse_name NVARCHAR(180) NOT NULL,
    address NVARCHAR(255),
    manager_name NVARCHAR(150)
);
GO

/* =====================================================
8. BANG PRODUCTS
===================================================== */

CREATE TABLE products (
    product_id INT IDENTITY(1,1) PRIMARY KEY,
    category_id INT NOT NULL,
    sku NVARCHAR(60) NOT NULL UNIQUE,
    product_name NVARCHAR(200) NOT NULL,
    unit NVARCHAR(30) NOT NULL DEFAULT N'Cái',
    purchase_price DECIMAL(15,2) NOT NULL DEFAULT 0,
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT FK_products_categories
        FOREIGN KEY (category_id)
        REFERENCES categories(category_id)
);
GO

/* =====================================================
9. BANG INVENTORY
===================================================== */

CREATE TABLE inventory (
    inventory_id INT IDENTITY(1,1) PRIMARY KEY,
    product_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    quantity_in_stock INT NOT NULL DEFAULT 0,

    CONSTRAINT UQ_inventory_product_warehouse
        UNIQUE (product_id, warehouse_id),

    CONSTRAINT FK_inventory_products
        FOREIGN KEY (product_id)
        REFERENCES products(product_id),

    CONSTRAINT FK_inventory_warehouses
        FOREIGN KEY (warehouse_id)
        REFERENCES warehouses(warehouse_id),

    CONSTRAINT CK_inventory_quantity
        CHECK (quantity_in_stock >= 0)
);
GO

/* =====================================================
10. BANG RECEIPTS
===================================================== */

CREATE TABLE receipts (
    receipt_id INT IDENTITY(1,1) PRIMARY KEY,
    receipt_code NVARCHAR(50) NOT NULL UNIQUE,
    supplier_id INT NULL,
    warehouse_id INT NOT NULL,
    user_id INT NOT NULL,
    note NVARCHAR(MAX),
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT FK_receipts_suppliers
        FOREIGN KEY (supplier_id)
        REFERENCES suppliers(supplier_id)
        ON DELETE SET NULL,

    CONSTRAINT FK_receipts_warehouses
        FOREIGN KEY (warehouse_id)
        REFERENCES warehouses(warehouse_id),

    CONSTRAINT FK_receipts_users
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
);
GO

/* =====================================================
11. BANG RECEIPT_DETAILS
===================================================== */

CREATE TABLE receipt_details (
    receipt_detail_id INT IDENTITY(1,1) PRIMARY KEY,
    receipt_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,

    CONSTRAINT FK_receipt_details_receipts
        FOREIGN KEY (receipt_id)
        REFERENCES receipts(receipt_id)
        ON DELETE CASCADE,

    CONSTRAINT FK_receipt_details_products
        FOREIGN KEY (product_id)
        REFERENCES products(product_id),

    CONSTRAINT CK_receipt_details_quantity
        CHECK (quantity > 0)
);
GO

/* =====================================================
12. BANG ISSUES
===================================================== */

CREATE TABLE issues (
    issue_id INT IDENTITY(1,1) PRIMARY KEY,
    issue_code NVARCHAR(50) NOT NULL UNIQUE,
    customer_id INT NULL,
    warehouse_id INT NOT NULL,
    user_id INT NOT NULL,
    note NVARCHAR(MAX),
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT FK_issues_customers
        FOREIGN KEY (customer_id)
        REFERENCES customers(customer_id)
        ON DELETE SET NULL,

    CONSTRAINT FK_issues_warehouses
        FOREIGN KEY (warehouse_id)
        REFERENCES warehouses(warehouse_id),

    CONSTRAINT FK_issues_users
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
);
GO

/* =====================================================
13. BANG ISSUE_DETAILS
===================================================== */

CREATE TABLE issue_details (
    issue_detail_id INT IDENTITY(1,1) PRIMARY KEY,
    issue_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,

    CONSTRAINT FK_issue_details_issues
        FOREIGN KEY (issue_id)
        REFERENCES issues(issue_id)
        ON DELETE CASCADE,

    CONSTRAINT FK_issue_details_products
        FOREIGN KEY (product_id)
        REFERENCES products(product_id),

    CONSTRAINT CK_issue_details_quantity
        CHECK (quantity > 0)
);
GO

/* =====================================================
14. BANG STOCKTAKES
===================================================== */

CREATE TABLE stocktakes (
    stocktake_id INT IDENTITY(1,1) PRIMARY KEY,
    product_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    user_id INT NOT NULL,
    system_quantity INT NOT NULL,
    actual_quantity INT NOT NULL,
    difference_quantity INT NOT NULL,
    note NVARCHAR(MAX),
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT FK_stocktakes_products
        FOREIGN KEY (product_id)
        REFERENCES products(product_id),

    CONSTRAINT FK_stocktakes_warehouses
        FOREIGN KEY (warehouse_id)
        REFERENCES warehouses(warehouse_id),

    CONSTRAINT FK_stocktakes_users
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
);
GO

/* =====================================================
15. BANG ACTIVITY_LOGS
===================================================== */

CREATE TABLE activity_logs (
    log_id BIGINT IDENTITY(1,1) PRIMARY KEY,
    user_id INT NOT NULL,
    action NVARCHAR(100) NOT NULL,
    detail NVARCHAR(255),
    created_at DATETIME2 NOT NULL DEFAULT SYSDATETIME(),

    CONSTRAINT FK_activity_logs_users
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
);
GO

/* =====================================================
16. DU LIEU MAU
===================================================== */

-- Tai khoan: admin / password
INSERT INTO users (
    username,
    password,
    full_name,
    role
)
VALUES (
    N'admin',
    N'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.',
    N'Quản trị viên',
    N'ADMIN'
);

-- Danh muc
INSERT INTO categories (category_name)
VALUES
(N'Máy tính'),
(N'Thiết bị mạng'),
(N'Thiết bị ngoại vi'),
(N'Linh kiện máy tính');

-- Nha cung cap
INSERT INTO suppliers (
    supplier_name,
    phone,
    email,
    address
)
VALUES
(N'Công ty Thiết bị Tin học ABC',
N'0909000001',
N'abc@example.com',
N'Vĩnh Long'),

(N'Cửa hàng Công nghệ XYZ',
N'0909000002',
N'xyz@example.com',
N'Cần Thơ');

-- Khach hang
INSERT INTO customers (
    customer_name,
    phone,
    email,
    address
)
VALUES
(N'Phòng thực hành A',
N'0911000001',
N'phongA@example.com',
N'Trà Vinh'),

(N'Trung tâm Tin học',
N'0911000002',
N'tth@example.com',
N'Trà Vinh');

-- Kho
INSERT INTO warehouses (
    warehouse_name,
    address,
    manager_name
)
VALUES
(N'Kho thiết bị chính',
N'Khoa Công nghệ Thông tin',
N'Nguyễn Văn A'),

(N'Kho thực hành',
N'Khu thực hành máy tính',
N'Trần Văn B');

-- San pham
INSERT INTO products (
    category_id,
    sku,
    product_name,
    unit,
    purchase_price
)
VALUES
(1, N'PC-001', N'Máy tính để bàn', N'Bộ', 12000000),
(2, N'NET-001', N'Bộ định tuyến Wi-Fi', N'Cái', 1500000),
(3, N'KB-001', N'Bàn phím USB', N'Cái', 180000),
(4, N'RAM-001', N'RAM 8GB DDR4', N'Thanh', 650000);

-- Khoi tao ton kho bang 0 cho cac san pham
-- tai cac kho
INSERT INTO inventory (
    product_id,
    warehouse_id,
    quantity_in_stock
)
SELECT
    p.product_id,
    w.warehouse_id,
    0
FROM products p
CROSS JOIN warehouses w;
GO

/* =====================================================
17. KIEM TRA DU LIEU
===================================================== */

SELECT * FROM users;
SELECT * FROM categories;
SELECT * FROM suppliers;
SELECT * FROM customers;
SELECT * FROM warehouses;
SELECT * FROM products;
SELECT * FROM inventory;

PRINT N'Đã tạo cơ sở dữ liệu warehouse_management thành công!';
GO
