<?php require 'config.php'; print_r(getConnection()->query('DESCRIBE presupuestos_ruta_semanal')->fetchAll(PDO::FETCH_ASSOC));
