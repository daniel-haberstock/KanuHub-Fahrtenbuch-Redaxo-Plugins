<?php
rex_sql::factory()->setQuery('DROP TABLE IF EXISTS `rex_news`');
rex_config::removeNamespace('news');
