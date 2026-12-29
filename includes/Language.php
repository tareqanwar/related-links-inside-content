<?php

namespace RLIC;

/** Small deterministic language helpers; explicit/plugin language assignments take precedence. */
final class Language
{
    public static function normalize(string $code): string
    {
        $code = strtolower(str_replace('_', '-', trim($code)));
        return preg_match('/^[a-z]{2,12}(?:-[a-z0-9]{2,12})?$/', $code) ? explode('-', $code)[0] : '';
    }

    public static function bounded(string $text, int $bytes): string
    {
        $text = substr($text, 0, $bytes);
        if (preg_match('//u', $text)) { return $text; }
        if (function_exists('mb_convert_encoding')) { return mb_convert_encoding($text, 'UTF-8', 'UTF-8'); }
        if (function_exists('iconv')) { return (string) iconv('UTF-8', 'UTF-8//IGNORE', $text); }
        return (string) preg_replace('/[\x80-\xFF]/', '', $text);
    }

    public static function lower(string $text): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }

    public static function fold(string $text): string
    {
        return strtr(self::lower($text), ['á'=>'a','à'=>'a','â'=>'a','ä'=>'a','ã'=>'a','å'=>'a','æ'=>'ae','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','ö'=>'o','õ'=>'o','œ'=>'oe','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n','ý'=>'y','ÿ'=>'y']);
    }

    public static function stopwords(string $language): array
    {
        $sets = [
            'en' => 'to of in on as is an at be by it or we my me do if so up the and for that this with from your have will are was were has not but into its can you our their they them then than also more about when what which who how where why been being would could should these those after before over under through between using use used without within',
            'fr' => 'les des une dans pour avec sur est sont aux par pas plus cette cet ces nous vous leur leurs comme etre avoir',
            'es' => 'los las una unos unas para con por del que como esta este estos estas son sus desde entre sobre pero mas',
            'de' => 'der die das den dem des ein eine einer einen und fur mit von ist sind auf aus nicht auch sich werden',
            'it' => 'gli dei delle della degli una uno per con che sono nella nelle nel non come questa questo suoi',
            'pt' => 'uma umas uns para com pelo pela pelos pelas que dos das nao sao esta este suas seus como entre sobre',
            'bn' => 'এবং একটি এই সেই থেকে জন্য সঙ্গে মধ্যে করা করে করার হয় ছিল আছে তার তাদের আমাদের আপনার বা কিন্তু এটি',
            'ar' => 'من إلى في على هذا هذه الذي التي عن مع كان كانت هو هي ليس بين خلال',
            'fa' => 'از به در با این برای که است آن را های یک می خود',
            'ur' => 'کے کی کو سے میں اور ایک یہ ہے ہیں وہ کا پر لئے',
            'ru' => 'для что это как при или его она они есть были который которая также через',
            'uk' => 'для що це як або його вона вони який яка також через буде були',
        ];
        return explode(' ', $sets[self::normalize($language)] ?? $sets['en']);
    }

    public static function infer(string $text, string $fallback): string
    {
        $text = self::fold(self::bounded($text, 16384));
        preg_match_all('/[\p{L}\p{M}]{2,}/u', $text, $matches);
        $words = array_fill_keys($matches[0], true);
        $scores = [];
        foreach (['en','fr','es','de','it','pt','bn','ar','fa','ur','ru','uk'] as $code) {
            $scores[$code] = count(array_intersect_key($words, array_fill_keys(self::stopwords($code), true)));
        }
        arsort($scores);
        $best = array_key_first($scores);
        $values = array_values($scores);
        if ($values[0] >= 2 && $values[0] > $values[1]) { return $best; }
        foreach (['Hiragana' => 'ja', 'Katakana' => 'ja', 'Hangul' => 'ko', 'Han' => 'zh', 'Bengali' => 'bn', 'Arabic' => 'arabic', 'Cyrillic' => 'cyrillic', 'Greek' => 'el'] as $script => $code) {
            if (preg_match('/\p{' . $script . '}/u', $text)) { return $code; }
        }
        return self::normalize($fallback) ?: 'en';
    }
}
