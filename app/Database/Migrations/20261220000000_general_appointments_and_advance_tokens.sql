-- Keep a booking without an advance payment as a general appointment.
-- A number is assigned only after the clinic confirms the full fee was received.
ALTER TABLE `appointments`
  MODIFY COLUMN `appointment_number` int(11) DEFAULT NULL COMMENT 'Token number; NULL for a general appointment before advance payment';

ALTER TABLE `payments`
  MODIFY COLUMN `payment_created_at` datetime NOT NULL COMMENT 'App time (IST), when payment was recorded';

-- Existing scheduled bookings have no verified advance-payment record, so
-- keep them as general appointments. Completed history keeps its old numbers.
UPDATE `appointments`
LEFT JOIN `payments` ON `payments`.`appointment_id` = `appointments`.`appointment_id`
SET `appointments`.`appointment_number` = NULL
WHERE `appointments`.`consultation_status` = 'scheduled'
  AND (`payments`.`payment_id` IS NULL
    OR `payments`.`payment_status` <> 'paid'
    OR `payments`.`payment_amount` < `appointments`.`consultation_fee`);
