<?php
/** @var rex_addon $this */

$addon    = rex_addon::get('news');
$readme   = $addon->getPath('README.md');

?>
<div class="page-header">
    <h1 class="rex-title">News – Dokumentation</h1>
</div>

<section class="rex-page-section">
    <p>
        <a href="<?= rex_url::backendPage('news/list') ?>" class="btn btn-default btn-sm">
            &larr; Zurück zur Übersicht
        </a>
        <a href="<?= rex_url::backendPage('news/settings') ?>" class="btn btn-default btn-sm">
            <i class="rex-icon fa-cog"></i> Einstellungen
        </a>
    </p>

    <?php if (!is_readable($readme)) : ?>
        <?= rex_view::error('README.md nicht gefunden unter <code>' . htmlspecialchars($readme) . '</code>') ?>
    <?php else :
        [$toc, $content] = rex_markdown::factory()->parseWithToc(
            rex_file::require($readme),
            2,
            3,
            [
                rex_markdown::SOFT_LINE_BREAKS => false,
                rex_markdown::HIGHLIGHT_PHP    => true,
            ]
        );

        $fragment = new rex_fragment();
        $fragment->setVar('content', $content, false);
        $fragment->setVar('toc', $toc, false);
        echo $fragment->parse('core/page/docs.php');
    endif; ?>
</section>
