<?php
class NewsletterCronjob extends rex_cronjob
{
    public function execute(): bool
    {
        $pending = rex_sql::factory()->getArray(
            'SELECT id FROM rex_newsletter
             WHERE status IN ("queued","sending") AND scheduled_at <= NOW()'
        );

        if (empty($pending)) {
            $this->setMessage('Keine fälligen Newsletter.');
            return true;
        }

        $chunkSize = max(1, (int)rex_config::get('newsletter', 'chunk_size', 50));
        $pause     = max(0, (int)rex_config::get('newsletter', 'chunk_pause', 60));

        $errors = [];
        foreach ($pending as $row) {
            try {
                $sender = new NewsletterSender((int)$row['id']);
                $sender->processChunk($chunkSize, $pause);
            } catch (Exception $e) {
                $errors[] = 'Newsletter #' . $row['id'] . ': ' . $e->getMessage();
            }
        }

        if (!empty($errors)) {
            $this->setMessage(implode('; ', $errors));
            return false;
        }

        $this->setMessage(count($pending) . ' Newsletter verarbeitet.');
        return true;
    }

    public function getTypeName(): string
    {
        return 'Newsletter versenden';
    }

    public function getParamFields(): array
    {
        return [];
    }
}
