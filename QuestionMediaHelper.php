<?php

class QuestionMediaHelper
{
    public static function parseQuestionContent($rawQuestion, $fallbackImage = null)
    {
        $rawQuestion = trim((string) $rawQuestion);
        $fallbackImage = trim((string) $fallbackImage);

        if ($rawQuestion === '' && $fallbackImage === '') {
            return [
                'text' => '',
                'image' => null
            ];
        }

        $questionBody = preg_replace('/^\s*\[html\]\s*/i', '', $rawQuestion);
        $questionBody = html_entity_decode($questionBody, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $questionBody = str_replace(['\\"', "\\'"], ['"', "'"], $questionBody);
        $imageUrl = null;

        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $questionBody, $matches)) {
            $imageUrl = trim((string) $matches[1]);
            $questionBody = preg_replace('/<img[^>]*>/i', '', $questionBody);
        }

        $questionBody = preg_replace('/<br\s*\/?>/i', "\n", $questionBody);
        $questionBody = strip_tags($questionBody);
        $questionBody = html_entity_decode($questionBody, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $questionBody = preg_replace("/\r\n|\r/", "\n", $questionBody);
        $questionBody = preg_replace("/\n{3,}/", "\n\n", $questionBody);
        $questionBody = trim((string) $questionBody);

        if ($imageUrl === null && $fallbackImage !== '') {
            $imageUrl = $fallbackImage;
        }

        return [
            'text' => $questionBody,
            'image' => $imageUrl ? self::normalizeImageSource($imageUrl) : null
        ];
    }

    public static function extractGoogleDriveFileId($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('~/(?:file/d|thumbnail)/([a-zA-Z0-9_-]{10,})~', $url, $matches)) {
            return $matches[1];
        }

        $query = parse_url($url, PHP_URL_QUERY);
        if ($query) {
            parse_str($query, $queryValues);
            if (!empty($queryValues['id']) && preg_match('/^[a-zA-Z0-9_-]{10,}$/', $queryValues['id'])) {
                return $queryValues['id'];
            }
        }

        return null;
    }

    public static function normalizeImageSource($rawPath)
    {
        $rawPath = trim((string) $rawPath);
        if ($rawPath === '') {
            return null;
        }

        $rawPath = html_entity_decode($rawPath, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $rawPath = str_replace(['\\"', "\\'"], ['"', "'"], $rawPath);

        if (preg_match('/drive\.google\.com|docs\.google\.com/i', $rawPath)) {
            $driveFileId = self::extractGoogleDriveFileId($rawPath);
            if (!empty($driveFileId)) {
                return 'https://drive.google.com/thumbnail?id=' . rawurlencode($driveFileId) . '&sz=w1600';
            }
        }

        if (preg_match('/^https?:\/\//i', $rawPath)) {
            return $rawPath;
        }

        $appBasePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        $normalizedPath = ltrim($rawPath, '/');
        return ($appBasePath !== '' ? $appBasePath : '') . '/' . $normalizedPath;
    }

    public static function parseOptionContent($rawOption)
    {
        $rawOption = trim((string) $rawOption);
        if ($rawOption === '') {
            return [
                'text' => '',
                'image' => null
            ];
        }

        $optionBody = html_entity_decode($rawOption, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $optionBody = str_replace(['\\"', "\\'"], ['"', "'"], $optionBody);
        $optionBody = preg_replace('/^\s*\[html\]\s*/i', '', $optionBody);

        $imageUrl = null;
        $text = $optionBody;

        if (preg_match('/\[\[\s*image\s*:\s*(https?:\/\/[^\]]+)\]\]/i', $optionBody, $matches)) {
            $imageUrl = trim((string) $matches[1]);
            $text = trim((string) preg_replace('/\[\[\s*image\s*:\s*https?:\/\/[^\]]+\]\]/i', '', $optionBody));
        } elseif (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $optionBody, $matches)) {
            $imageUrl = trim((string) $matches[1]);
            $text = trim((string) preg_replace('/<img[^>]*>/i', '', $optionBody));
        } elseif (preg_match('/^https?:\/\/\S+$/i', $optionBody)) {
            $imageUrl = $optionBody;
            $text = '';
        }

        $text = preg_replace('/<br\s*\/?>/i', "\n", (string) $text);
        $text = strip_tags((string) $text);
        $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\r\n|\r/", "\n", (string) $text);
        $text = preg_replace("/\n{3,}/", "\n\n", (string) $text);
        $text = trim((string) $text);

        return [
            'text' => $text,
            'image' => $imageUrl ? self::normalizeImageSource($imageUrl) : null
        ];
    }
}

?>
