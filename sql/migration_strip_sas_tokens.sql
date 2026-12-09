-- Elimină token-ul SAS Azure (?sp=...&sig=...) din URL-urile pozelor salvate în baza de date.
-- Containerul „poze” are citire publică, deci pozele se văd și fără token.
-- Rulează în phpMyAdmin DUPĂ ce ai regenerat cheia în Azure (vechiul token devine oricum invalid).

UPDATE products
SET image = SUBSTRING_INDEX(image, '?', 1)
WHERE image LIKE '%.blob.core.windows.net/%?%';

UPDATE product_images
SET image_url = SUBSTRING_INDEX(image_url, '?', 1)
WHERE image_url LIKE '%.blob.core.windows.net/%?%';

UPDATE about_gallery_images
SET image_url = SUBSTRING_INDEX(image_url, '?', 1)
WHERE image_url LIKE '%.blob.core.windows.net/%?%';
