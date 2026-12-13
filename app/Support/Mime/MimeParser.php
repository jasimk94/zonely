<?php

namespace App\Support\Mime;

/**
 * Small RFC 5322 / MIME parser for inbound mail (cPanel "pipe to program", raw uploads).
 * Pure PHP (iconv/mbstring only), so it runs on shared hosting without the mailparse extension.
 * Handles header unfolding, encoded words, nested multiparts, base64 / quoted-printable,
 * charsets, inline/attached files. Limits keep a hostile message from exhausting memory.
 */
class MimeParser
{
    private const MAX_DEPTH = 8;

    private const MAX_PARTS = 100;

    private int $parts = 0;

    /**
     * @return array{headers: array<string, list<string>>, subject: ?string, from_address: ?string, from_name: ?string,
     *   to: list<string>, cc: list<string>, reply_to: ?string, message_id: ?string, in_reply_to: ?string,
     *   text: string, html: string, attachments: list<array{filename:string,content_type:string,content:string}>}
     */
    public function parse(string $raw): array
    {
        $this->parts = 0;
        $raw = str_replace("\r\n", "\n", $raw);
        [$headers, $body] = $this->split($raw);
        $out = ['text' => '', 'html' => '', 'attachments' => []];
        $this->walk($headers, $body, $out, 0);

        $from = $this->addresses($this->header($headers, 'from'))[0] ?? null;

        return [
            'headers' => $headers,
            'subject' => $this->header($headers, 'subject'),
            'from_address' => $from['address'] ?? null,
            'from_name' => $from['name'] ?? null,
            'to' => array_column($this->addresses($this->header($headers, 'to')), 'address'),
            'cc' => array_column($this->addresses($this->header($headers, 'cc')), 'address'),
            'reply_to' => $this->addresses($this->header($headers, 'reply-to'))[0]['address'] ?? null,
            'message_id' => $this->header($headers, 'message-id'),
            'in_reply_to' => $this->header($headers, 'in-reply-to'),
            'text' => $out['text'],
            'html' => $out['html'],
            'attachments' => $out['attachments'],
        ];
    }

    /** @return array{0: array<string, list<string>>, 1: string} */
    private function split(string $raw): array
    {
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $head = preg_replace("/\n[ \t]+/", ' ', $head); // unfold
        $headers = [];
        foreach (explode("\n", (string) $head) as $line) {
            if (preg_match('/^([!-9;-~]+):[ \t]*(.*)$/', $line, $m)) {
                $headers[strtolower($m[1])][] = trim($m[2]);
            }
        }

        return [$headers, $body];
    }

    private function header(array $headers, string $name): ?string
    {
        $v = $headers[$name][0] ?? null;

        return $v === null ? null : $this->decodeWords($v);
    }

    public function decodeWords(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return $value;
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded !== false ? $decoded : mb_decode_mimeheader($value);
    }

    /** @return array{0: string, 1: array<string, string>} value + lower-cased parameters */
    private function params(?string $value): array
    {
        $value = (string) $value;
        $main = strtolower(trim(strtok($value, ';') ?: ''));
        $params = [];
        if (preg_match_all('/;\s*([\w*.-]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/', $value, $m, PREG_SET_ORDER)) {
            foreach ($m as $p) {
                $key = strtolower($p[1]);
                $val = trim($p[2]);
                if (str_starts_with($val, '"')) {
                    $val = (string) preg_replace('/\\\\(.)/s', '$1', substr($val, 1, -1));
                }
                $encoded = str_ends_with($key, '*');          // RFC 2231: name*=charset'lang'%XX
                $key = rtrim($key, '*');
                $continued = (bool) preg_match('/^(.+)\*(\d+)$/', $key, $c); // RFC 2231: name*0=, name*1=
                $base = $continued ? $c[1] : $key;
                if ($encoded) {
                    $val = rawurldecode((string) preg_replace("/^[\w-]*'[\w-]*'/", '', $val));
                }
                $params[$base] = $continued ? ($params[$base] ?? '').$val : $val;
            }
        }

        return [$main, $params];
    }

    private function walk(array $headers, string $body, array &$out, int $depth): void
    {
        if (++$this->parts > self::MAX_PARTS || $depth > self::MAX_DEPTH) {
            return;
        }
        [$type, $ctParams] = $this->params($headers['content-type'][0] ?? 'text/plain');
        $type = $type ?: 'text/plain';

        if (str_starts_with($type, 'multipart/') && ! empty($ctParams['boundary'])) {
            $b = preg_quote($ctParams['boundary'], '/');
            $chunks = preg_split('/^--'.$b.'(?:--)?[ \t]*$/m', $body) ?: [];
            array_shift($chunks); // preamble
            foreach ($chunks as $chunk) {
                $chunk = ltrim($chunk, "\n");
                if (trim($chunk) === '') {
                    continue;
                }
                [$h, $bd] = $this->split($chunk);
                $this->walk($h, rtrim($bd, "\n"), $out, $depth + 1);
            }

            return;
        }
        if ($type === 'message/rfc822') {
            $out['attachments'][] = ['filename' => 'forwarded-message.eml', 'content_type' => 'message/rfc822', 'content' => $body];

            return;
        }

        $content = $this->decodeBody($body, strtolower(trim($headers['content-transfer-encoding'][0] ?? '7bit')));
        [$disposition, $dParams] = $this->params($headers['content-disposition'][0] ?? '');
        $filename = $dParams['filename'] ?? $ctParams['name'] ?? null;
        $isAttachment = $disposition === 'attachment' || ($filename !== null && ! in_array($type, ['text/plain', 'text/html'], true)) || ($filename !== null && $disposition !== 'inline');

        if (! $isAttachment && in_array($type, ['text/plain', 'text/html'], true)) {
            $content = $this->toUtf8($content, $ctParams['charset'] ?? 'UTF-8');
            $key = $type === 'text/html' ? 'html' : 'text';
            $out[$key] .= ($out[$key] !== '' ? "\n" : '').$content;

            return;
        }
        $out['attachments'][] = [
            'filename' => $this->safeName($filename !== null ? $this->decodeWords($filename) : 'attachment'),
            'content_type' => $type,
            'content' => $content,
        ];
    }

    private function decodeBody(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    private function toUtf8(string $s, string $charset): string
    {
        $charset = strtoupper(trim($charset, " \"'"));
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'US-ASCII') {
            return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        }
        $r = @iconv($charset, 'UTF-8//IGNORE', $s);

        return $r !== false ? $r : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    }

    private function safeName(string $name): string
    {
        $name = trim(str_replace(['/', '\\', "\0"], '_', $name));

        return mb_substr($name !== '' ? $name : 'attachment', 0, 200);
    }

    /** @return list<array{address: string, name: ?string}> */
    public function addresses(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        $list = [];
        // Split on commas that are not inside quotes or angle brackets.
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)(?![^<]*>)/', $value) as $part) {
            $part = trim($part);
            if (preg_match('/^(.*)<([^>]+)>\s*$/', $part, $m)) {
                $name = trim(trim($m[1]), '"');
                $addr = trim($m[2]);
            } else {
                $name = null;
                $addr = trim($part, ' <>');
            }
            $addr = strtolower($addr);
            if (filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                $list[] = ['address' => $addr, 'name' => $name !== null && $name !== '' ? $this->decodeWords($name) : null];
            }
        }

        return $list;
    }
}
