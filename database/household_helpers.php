<?php

const HOUSEHOLD_CODES_PER_HOUSEHOLD = 1;

function generate_household_access_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $password = '';
    $last_index = strlen($alphabet) - 1;

    for ($index = 0; $index < 12; $index++) {
        $password .= $alphabet[random_int(0, $last_index)];
    }

    return $password;
}

function create_household_code_batch(
    mysqli $conn,
    int $household_id,
    int $first_code_number,
    int $count
): void {
    $insert = $conn->prepare(
        'INSERT INTO household_codes
            (household_id, code_number, house_code, access_password)
         VALUES (?, ?, ?, ?)'
    );

    for ($offset = 0; $offset < $count; $offset++) {
        $code_number = $first_code_number + $offset;
        $house_code = sprintf('CDO-%04d-%03d', $household_id, $code_number);
        $access_password = generate_household_access_password();
        $insert->bind_param(
            'iiss',
            $household_id,
            $code_number,
            $house_code,
            $access_password
        );
        $insert->execute();
    }
}

function ensure_household_code_batches(mysqli $conn): void
{
    $household_ids = [];
    $households_result = $conn->query('SELECT id FROM households ORDER BY id');
    while ($row = $households_result->fetch_assoc()) {
        $household_ids[] = (int) $row['id'];
    }

    foreach ($household_ids as $household_id) {
        $conn->begin_transaction();

        try {
            $lock = $conn->prepare('SELECT id FROM households WHERE id = ? FOR UPDATE');
            $lock->bind_param('i', $household_id);
            $lock->execute();
            if (!$lock->get_result()->fetch_assoc()) {
                $conn->commit();
                continue;
            }

            $count_query = $conn->prepare(
                'SELECT COUNT(*) AS code_count, COALESCE(MAX(code_number), 0) AS max_code_number
                 FROM household_codes
                 WHERE household_id = ?'
            );
            $count_query->bind_param('i', $household_id);
            $count_query->execute();
            $code_stats = $count_query->get_result()->fetch_assoc();
            $code_count = (int) $code_stats['code_count'];
            $target_code_count = HOUSEHOLD_CODES_PER_HOUSEHOLD;

            if ($code_count < $target_code_count) {
                create_household_code_batch(
                    $conn,
                    $household_id,
                    (int) $code_stats['max_code_number'] + 1,
                    $target_code_count - $code_count
                );
            }

            $primary_code_query = $conn->prepare(
                'SELECT id FROM household_codes
                 WHERE household_id = ?
                 ORDER BY code_number
                 LIMIT 1
                 FOR UPDATE'
            );
            $primary_code_query->bind_param('i', $household_id);
            $primary_code_query->execute();
            $primary_code = $primary_code_query->get_result()->fetch_assoc();
            if (!$primary_code) {
                throw new RuntimeException('A household does not have a registration code.');
            }

            $primary_code_id = (int) $primary_code['id'];
            $assign_unlinked_members = $conn->prepare(
                'UPDATE users
                 SET household_code_id = ?
                 WHERE household_id = ? AND household_code_id IS NULL'
            );
            $assign_unlinked_members->bind_param('ii', $primary_code_id, $household_id);
            $assign_unlinked_members->execute();

            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
    }
}
