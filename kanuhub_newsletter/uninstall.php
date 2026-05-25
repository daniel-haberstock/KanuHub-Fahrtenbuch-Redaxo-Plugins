<?php
// Tabellen bleiben absichtlich erhalten (historische Daten / Protokoll)
foreach (['chunk_size','chunk_pause','newsletter_category_id','default_sender_email','default_sender_name'] as $key) {
    rex_config::remove('newsletter', $key);
}
