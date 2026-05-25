<?php
class NewsletterSender
{
    private int $newsletterId;
    private array $newsletter;
    private string $siteUrl;

    public function __construct(int $newsletterId)
    {
        $this->newsletterId = $newsletterId;
        $rows = rex_sql::factory()->getArray(
            'SELECT * FROM rex_newsletter WHERE id = ? LIMIT 1',
            [$newsletterId]
        );
        if (empty($rows)) {
            throw new RuntimeException('Newsletter #' . $newsletterId . ' nicht gefunden.');
        }
        $this->newsletter = $rows[0];
        $this->siteUrl = rtrim(rex::getServer(), '/');
    }

    // ----------------------------------------------------------------
    // Queue erstellen (beim "In Warteschlange"-Klick)
    // ----------------------------------------------------------------
    public function buildQueue(): int
    {
        $groups = array_filter(array_map('trim', explode(',', $this->newsletter['recipient_groups'])));

        $where = 'status = 1 AND email NOT LIKE "%@paddel-freude.de"';
        $params = [];

        if (!empty($groups)) {
            $groupClauses = [];
            foreach ($groups as $gid) {
                $groupClauses[] = 'FIND_IN_SET(?, ycom_groups)';
                $params[] = (string)$gid;
            }
            $where .= ' AND (' . implode(' OR ', $groupClauses) . ')';
        }

        $users = rex_sql::factory()->getArray(
            'SELECT id, email FROM rex_ycom_user WHERE ' . $where,
            $params
        );

        $count = 0;
        foreach ($users as $user) {
            $existing = rex_sql::factory()->getArray(
                'SELECT id FROM rex_newsletter_queue WHERE newsletter_id = ? AND user_id = ? LIMIT 1',
                [$this->newsletterId, $user['id']]
            );
            if (!empty($existing)) continue;

            $token = bin2hex(random_bytes(16));
            rex_sql::factory()->setQuery(
                'INSERT INTO rex_newsletter_queue (newsletter_id, user_id, email, token, status) VALUES (?, ?, ?, ?, "pending")',
                [$this->newsletterId, $user['id'], $user['email'], $token]
            );
            $count++;
        }

        rex_sql::factory()->setQuery(
            'UPDATE rex_newsletter SET status = "queued", total_count = ? WHERE id = ?',
            [$count, $this->newsletterId]
        );

        return $count;
    }

    // ----------------------------------------------------------------
    // Chunk verarbeiten
    // ----------------------------------------------------------------
    public function processChunk(int $chunkSize, int $pauseSeconds): void
    {
        rex_sql::factory()->setQuery(
            'UPDATE rex_newsletter SET status = "sending" WHERE id = ? AND status IN ("queued","sending")',
            [$this->newsletterId]
        );

        $emailHtml = $this->buildEmailHtml();

        $processed = 0;
        while (true) {
            $pending = rex_sql::factory()->getArray(
                'SELECT id, email, token FROM rex_newsletter_queue WHERE newsletter_id = ? AND status = "pending" LIMIT ?',
                [$this->newsletterId, $chunkSize]
            );

            if (empty($pending)) break;

            foreach ($pending as $entry) {
                $personalizedHtml = $this->personalizeHtml($emailHtml, (int)$entry['id'], $entry['token']);
                $this->sendOne($entry['email'], $personalizedHtml, (int)$entry['id']);
                $processed++;
            }

            $remaining = rex_sql::factory()->getArray(
                'SELECT COUNT(*) AS cnt FROM rex_newsletter_queue WHERE newsletter_id = ? AND status = "pending"',
                [$this->newsletterId]
            );
            if (empty($remaining) || (int)$remaining[0]['cnt'] === 0) break;

            sleep($pauseSeconds);
        }

        $counts = rex_sql::factory()->getArray(
            'SELECT
                SUM(status = "sent")   AS sent_count,
                SUM(status = "failed") AS failed_count
             FROM rex_newsletter_queue WHERE newsletter_id = ?',
            [$this->newsletterId]
        );

        rex_sql::factory()->setQuery(
            'UPDATE rex_newsletter SET status = "sent", sent_count = ?, failed_count = ? WHERE id = ?',
            [(int)($counts[0]['sent_count'] ?? 0), (int)($counts[0]['failed_count'] ?? 0), $this->newsletterId]
        );
    }

    // ----------------------------------------------------------------
    // Vorschau an eine einzelne Adresse senden
    // ----------------------------------------------------------------
    public function sendPreview(string $toEmail): void
    {
        $html = $this->buildEmailHtml(preview: true);
        $mail = $this->createMailer($toEmail);
        $mail->Subject = '[VORSCHAU] ' . $this->newsletter['subject'];
        $mail->Body    = $html;
        $mail->send();
    }

    // ----------------------------------------------------------------
    // Interne Hilfsmethoden
    // ----------------------------------------------------------------
    private function sendOne(string $email, string $html, int $queueId): void
    {
        try {
            $mail = $this->createMailer($email);
            $mail->Body = $html;
            $mail->send();
            rex_sql::factory()->setQuery(
                'UPDATE rex_newsletter_queue SET status = "sent", sent_at = NOW() WHERE id = ?',
                [$queueId]
            );
        } catch (Exception $e) {
            rex_sql::factory()->setQuery(
                'UPDATE rex_newsletter_queue SET status = "failed", error_message = ? WHERE id = ?',
                [$e->getMessage(), $queueId]
            );
        }
    }

    private function createMailer(string $toEmail): rex_mailer
    {
        $mail = new rex_mailer();
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->addAddress($toEmail);
        $mail->From     = $this->newsletter['sender_email'];
        $mail->FromName = $this->newsletter['sender_name'];
        $mail->addReplyTo($this->newsletter['sender_email'], $this->newsletter['sender_name']);
        $mail->Subject  = $this->newsletter['subject'];
        return $mail;
    }

    private function buildEmailHtml(bool $preview = false): string
    {
        $articleBody = '';
        if ($this->newsletter['article_id'] > 0) {
            try {
                ob_start();
                $ac = new rex_article_content((int)$this->newsletter['article_id'], 1);
                $articleBody = $ac->getArticle();
                if (ob_get_length() > 0) {
                    $articleBody = ob_get_clean() . $articleBody;
                } else {
                    ob_end_clean();
                }
            } catch (Exception $e) {
                $articleBody = '<p>Fehler beim Laden des Artikels.</p>';
            }
        }

        // Track links (replace hrefs with tracking URLs) – not for previews
        if (!$preview) {
            $articleBody = $this->registerAndReplaceLinks($articleBody);
        }

        $headerImg = '';
        if ($this->newsletter['header_media'] !== '') {
            $imgUrl = $this->siteUrl . '/media/' . rawurlencode($this->newsletter['header_media']);
            $headerImg = '<img src="' . htmlspecialchars($imgUrl, ENT_QUOTES) . '" alt="" style="display:block;width:100%;max-width:600px;height:auto;border:0;" />';
        }

        $preheader = htmlspecialchars($this->newsletter['preheader'], ENT_QUOTES);
        $subject   = htmlspecialchars($this->newsletter['subject'], ENT_QUOTES);

        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>{$subject}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;">
<!-- preheader -->
<span style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{$preheader}&nbsp;&#847;&nbsp;&#847;&nbsp;&#847;&nbsp;&#847;&nbsp;&#847;&nbsp;&#847;</span>
<table width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#f4f4f4">
  <tr>
    <td align="center" style="padding:20px 10px;">
      <table width="600" border="0" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:4px;overflow:hidden;">
        <!-- Header image -->
        <tr><td style="padding:0;">{$headerImg}</td></tr>
        <!-- Body -->
        <tr>
          <td style="padding:24px 32px;color:#333333;font-size:15px;line-height:1.6;">
            {$articleBody}
          </td>
        </tr>
        <!-- Footer -->
        <tr>
          <td style="padding:16px 32px;background:#f0f0f0;font-size:12px;color:#888888;text-align:center;border-top:1px solid #e0e0e0;">
            Mein Verein e.V. &bull; Diese E-Mail wurde an Sie als Mitglied gesendet.
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
    }

    private function personalizeHtml(string $html, int $queueId, string $token): string
    {
        // Insert open pixel before </body>
        $pixelUrl = $this->siteUrl . '/?pf_nl_open=' . urlencode($token);
        $pixel = '<img src="' . htmlspecialchars($pixelUrl, ENT_QUOTES) . '" width="1" height="1" style="display:none;border:0;" alt="" />';
        $html = str_replace('</body>', $pixel . '</body>', $html);

        // Replace tracking placeholders inserted by registerAndReplaceLinks()
        $html = str_replace('{{NL_TOKEN}}', urlencode($token), $html);

        return $html;
    }

    private function registerAndReplaceLinks(string $html): string
    {
        return preg_replace_callback(
            '/href=["\']([^"\'#][^"\']*)["\']/',
            function (array $m) {
                $url = $m[1];

                // Skip mailto:, tel:, javascript:
                if (preg_match('/^(mailto:|tel:|javascript:)/i', $url)) {
                    return $m[0];
                }

                // Look up or create link record
                $existing = rex_sql::factory()->getArray(
                    'SELECT short_key FROM rex_newsletter_links WHERE newsletter_id = ? AND url = ? LIMIT 1',
                    [$this->newsletterId, $url]
                );

                if (!empty($existing)) {
                    $shortKey = $existing[0]['short_key'];
                } else {
                    $shortKey = substr(bin2hex(random_bytes(6)), 0, 12);
                    rex_sql::factory()->setQuery(
                        'INSERT INTO rex_newsletter_links (newsletter_id, short_key, url) VALUES (?, ?, ?)',
                        [$this->newsletterId, $shortKey, $url]
                    );
                }

                $trackUrl = $this->siteUrl . '/?pf_nl_click={{NL_TOKEN}}&pf_nl_link=' . urlencode($shortKey);
                return 'href="' . htmlspecialchars($trackUrl, ENT_QUOTES) . '"';
            },
            $html
        );
    }
}
