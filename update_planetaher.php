<?php
// update_planetaher.php - Update Planeta Her configuration in database
require_once 'db.php';

$stmt = $db->prepare("UPDATE stores SET 
    search_url_template = :template,
    price_selector = :price,
    link_selector = :link,
    title_selector = :title,
    availability_selector = :avail,
    image_selector = :img
WHERE name = 'Planeta Her' OR search_url_template LIKE '%planetaher.cz%'");

$stmt->execute([
    ':template' => 'https://www.planetaher.cz/vyhledavani/?string=',
    ':price' => '.price-final',
    ':link' => '.name',
    ':title' => '.name',
    ':avail' => '.availability',
    ':img' => 'a.image img'
]);

echo "Planeta Her store updated in database. Rows affected: " . $stmt->rowCount() . "\n";

$updated = $db->query("SELECT * FROM stores WHERE name = 'Planeta Her'")->fetch(PDO::FETCH_ASSOC);
print_r($updated);
