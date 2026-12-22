-- Add editable display fields to product_reviews so admins can edit reviewer name & location cleanly
ALTER TABLE `product_reviews`
  ADD COLUMN `reviewer_name` VARCHAR(120) NULL DEFAULT NULL AFTER `country_id`,
  ADD COLUMN `reviewer_location` VARCHAR(100) NULL DEFAULT NULL AFTER `reviewer_name`;
