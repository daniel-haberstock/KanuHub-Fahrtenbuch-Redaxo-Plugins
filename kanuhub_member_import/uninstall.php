<?php
rex_sql::factory()->setQuery('DROP TABLE IF EXISTS `rex_import_log`');
rex_dir::delete(rex_path::addonData('member_import'));
