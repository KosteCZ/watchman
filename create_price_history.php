<?php
$db = new PDO('sqlite:watchman.db');
$db->exec('CREATE TABLE IF NOT EXISTS price_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT, 
    product_id INTEGER NOT NULL, 
    store_id INTEGER NOT NULL, 
    price TEXT, 
    check_date DATE NOT NULL, 
    FOREIGN KEY (product_id) REFERENCES products(id), 
    FOREIGN KEY (store_id) REFERENCES stores(id), 
    UNIQUE(product_id, store_id, check_date)
)');
echo "Table created.";
?>
