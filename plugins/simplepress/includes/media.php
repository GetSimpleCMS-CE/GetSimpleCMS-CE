<?php
if (!defined('IN_GS')) { die('You cannot load this file directly!'); }

# ==============================================================================
# 1. FUNKCJA GENEROWANIA MINIATUR (HD 400PX + WYOSTRZANIE + WYMUSZANIE)
# ==============================================================================
if (!function_exists('sp_media_normalize_subdir')) {
    /**
     * Normalize a path relative to data/uploads/.
     * Strips empty, "." and ".." segments and always returns a trailing slash
     * (or an empty string for the uploads root).
     */
    function sp_media_normalize_subdir($subdir)
    {
        if (!is_scalar($subdir)) {
            return '';
        }
        $subdir = str_replace('\\', '/', (string) $subdir);
        $parts = [];
        foreach (explode('/', $subdir) as $part) {
            $part = trim($part);
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }
        return !empty($parts) ? implode('/', $parts) . '/' : '';
    }
}

if (!function_exists('wp_simple_generate_thumbnail')) {
    function wp_simple_generate_thumbnail($filename, $force = false, $subdir = '') {
        $filename = basename((string) $filename);
        $subdir = sp_media_normalize_subdir($subdir);
        $upload_dir = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
        $thumb_dir  = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';

        if ($subdir !== '') {
            $upload_dir .= $subdir;
            $thumb_dir .= $subdir;
        }

        if (!is_dir($thumb_dir)) {
            @mkdir($thumb_dir, 0755, true);
        }

        $src_file = $upload_dir . $filename;
        $dst_file = $thumb_dir . 'thumbsm.' . $filename;

        if (!file_exists($src_file)) return false;

        // Jeśli miniatura istnieje i nie wymuszamy odświeżenia, a oryginał nie jest nowszy - pomiń
        if (!$force && file_exists($dst_file) && filemtime($dst_file) >= filemtime($src_file)) {
            return true;
        }

        $info = @getimagesize($src_file);
        if (!$info) return false;

        $mime = $info['mime'];
        switch ($mime) {
            case 'image/jpeg': $img = @imagecreatefromjpeg($src_file); break;
            case 'image/png':  $img = @imagecreatefrompng($src_file); break;
            case 'image/gif':  $img = @imagecreatefromgif($src_file); break;
            case 'image/webp': $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src_file) : false; break;
            default: return false;
        }

        if (!$img) return false;

        $width  = $info[0];
        $height = $info[1];

        // Ochrona pamięci GD: dla bardzo dużych zdjęć pomijamy miniaturę,
        // sam upload pozostaje dozwolony.
        $max_pixels = function_exists('sp_media_max_thumbnail_pixels') ? sp_media_max_thumbnail_pixels() : 30000000;
        if (((int) $width * (int) $height) > $max_pixels) {
            return false;
        }

        // Rozdzielczość bazowa HD 400px (idealna ostrość na ekranach Retina / HiDPI)
        $target_w = 400;
        $target_h = 400;

        $ratio = min($target_w / $width, $target_h / $height);
        $new_w = max(1, (int)($width * $ratio));
        $new_h = max(1, (int)($height * $ratio));

        $thumb = imagecreatetruecolor($new_w, $new_h);

        // Pełna przezroczystość dla PNG/WebP/GIF
        if ($mime === 'image/png' || $mime === 'image/webp' || $mime === 'image/gif') {
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            $transparent = imagecolorallocatealpha($thumb, 255, 255, 255, 127);
            imagefilledrectangle($thumb, 0, 0, $new_w, $new_h, $transparent);
        }

        imagecopyresampled($thumb, $img, 0, 0, 0, 0, $new_w, $new_h, $width, $height);

        // Lekkie wyostrzenie po zmniejszeniu (unsharp mask)
        if ($mime === 'image/jpeg' || $mime === 'image/webp') {
            $sharpenMatrix = [
                [-1, -1, -1],
                [-1, 16, -1],
                [-1, -1, -1]
            ];
            $divisor = 8;
            $offset = 0;
            @imageconvolution($thumb, $sharpenMatrix, $divisor, $offset);
        }

        // Zapis z maksymalnymi parametrami jakości
        switch ($mime) {
            case 'image/jpeg': 
                @imagejpeg($thumb, $dst_file, 93);
                break;
            case 'image/png':  
                @imagepng($thumb, $dst_file, 2);
                break;
            case 'image/gif':  
                @imagegif($thumb, $dst_file); 
                break;
            case 'image/webp': 
                @imagewebp($thumb, $dst_file, 92); 
                break;
        }

        imagedestroy($img);
        imagedestroy($thumb);
        return true;
    }
}

# ==============================================================================
# 1B. WSPÓLNE API BIBLIOTEKI MEDIÓW (ADMIN + FRONT CUSTOMIZER)
# ==============================================================================
if (!function_exists('sp_media_library_image_extensions')) {
    function sp_media_library_image_extensions()
    {
        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'ico', 'svg'];
    }
}

/*
 * Media upload configuration.
 *
 * Global overrides (e.g. from gsconfig.php or another plugin):
 *   $GLOBALS['sp_media_upload_groups']         = ['image' => [...], 'document' => [...]];
 *   $GLOBALS['sp_media_upload_extensions']     = ['jpg', 'pdf', ...];
 *   $GLOBALS['sp_media_upload_mime_whitelist'] = ['ext' => ['mime/type', ...]];
 *   $GLOBALS['sp_media_upload_max_bytes']      = 0; // 0 = tylko limity PHP
 *   $GLOBALS['sp_media_max_thumbnail_pixels']  = 30000000;
 */
if (!function_exists('sp_media_upload_groups')) {
    function sp_media_upload_groups()
    {
        if (isset($GLOBALS['sp_media_upload_groups']) && is_array($GLOBALS['sp_media_upload_groups'])) {
            return $GLOBALS['sp_media_upload_groups'];
        }
        return [
            'image'    => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'ico', 'svg'],
            'document' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'rtf', 'md', 'epub'],
            'audio'    => ['mp3', 'wav', 'ogg', 'flac', 'm4a'],
            'video'    => ['mp4', 'webm', 'mov', 'avi', 'mkv'],
            'archive'  => ['zip', '7z', 'tar', 'gz'],
        ];
    }
}

if (!function_exists('sp_media_upload_extensions')) {
    function sp_media_upload_extensions()
    {
        if (isset($GLOBALS['sp_media_upload_extensions']) && is_array($GLOBALS['sp_media_upload_extensions'])) {
            $custom = [];
            foreach ($GLOBALS['sp_media_upload_extensions'] as $ext) {
                $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $ext));
                if ($ext !== '') {
                    $custom[] = $ext;
                }
            }
            if ($custom) {
                return array_values(array_unique($custom));
            }
        }

        $extensions = [];
        foreach (sp_media_upload_groups() as $group) {
            foreach ((array) $group as $ext) {
                $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $ext));
                if ($ext !== '') {
                    $extensions[] = $ext;
                }
            }
        }
        return array_values(array_unique($extensions));
    }
}

if (!function_exists('sp_media_library_upload_extensions')) {
    function sp_media_library_upload_extensions()
    {
        return sp_media_upload_extensions();
    }
}

if (!function_exists('sp_media_upload_mime_whitelist')) {
    function sp_media_upload_mime_whitelist()
    {
        $zip = ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip', 'application/octet-stream'];
        $ole = ['application/CDFV2', 'application/cdfv2', 'application/x-ole-storage', 'application/octet-stream'];
        $map = [
            'jpg'   => ['image/jpeg', 'image/pjpeg'],
            'jpeg'  => ['image/jpeg', 'image/pjpeg'],
            'png'   => ['image/png', 'image/x-png'],
            'gif'   => ['image/gif'],
            'webp'  => ['image/webp'],
            'ico'   => ['image/x-icon', 'image/vnd.microsoft.icon', 'image/ico', 'image/icon', 'application/octet-stream'],
            'svg'   => ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain'],

            'pdf'   => ['application/pdf', 'application/x-pdf'],

            'doc'   => array_merge(['application/msword'], $ole),
            'docx'  => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $zip),
            'xls'   => array_merge(['application/vnd.ms-excel'], $ole),
            'xlsx'  => array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $zip),
            'ppt'   => array_merge(['application/vnd.ms-powerpoint'], $ole),
            'pptx'  => array_merge(['application/vnd.openxmlformats-officedocument.presentationml.presentation'], $zip),
            'odt'   => array_merge(['application/vnd.oasis.opendocument.text'], $zip),
            'ods'   => array_merge(['application/vnd.oasis.opendocument.spreadsheet'], $zip),
            'odp'   => array_merge(['application/vnd.oasis.opendocument.presentation'], $zip),
            'txt'   => ['text/plain'],
            'csv'   => ['text/csv', 'text/plain', 'application/csv'],
            'rtf'   => ['application/rtf', 'text/rtf', 'text/plain'],
            'md'    => ['text/markdown', 'text/plain', 'text/x-markdown'],
            'epub'  => array_merge(['application/epub+zip'], $zip),

            'mp3'   => ['audio/mpeg', 'audio/mp3', 'audio/mpeg3', 'audio/x-mpeg-3', 'application/octet-stream'],
            'wav'   => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave', 'application/octet-stream'],
            'ogg'   => ['audio/ogg', 'application/ogg', 'video/ogg', 'application/octet-stream'],
            'flac'  => ['audio/flac', 'audio/x-flac', 'application/octet-stream'],
            'm4a'   => ['audio/mp4', 'audio/x-m4a', 'video/mp4', 'application/octet-stream'],

            'mp4'   => ['video/mp4', 'application/mp4', 'application/octet-stream'],
            'webm'  => ['video/webm', 'audio/webm', 'application/octet-stream'],
            'mov'   => ['video/quicktime', 'video/mov', 'application/octet-stream'],
            'avi'   => ['video/x-msvideo', 'video/avi', 'video/msvideo', 'application/octet-stream'],
            'mkv'   => ['video/x-matroska', 'video/matroska', 'application/x-matroska', 'application/octet-stream'],

            'zip'   => array_merge($zip, ['application/octet-stream']),
            '7z'    => ['application/x-7z-compressed', 'application/octet-stream'],
            'tar'   => ['application/x-tar', 'application/tar', 'application/octet-stream'],
            'gz'    => ['application/gzip', 'application/x-gzip', 'application/octet-stream'],
        ];

        foreach ($map as $ext => $mimes) {
            $map[$ext] = array_values(array_unique(array_map('strtolower', $mimes)));
        }

        if (isset($GLOBALS['sp_media_upload_mime_whitelist']) && is_array($GLOBALS['sp_media_upload_mime_whitelist'])) {
            foreach ($GLOBALS['sp_media_upload_mime_whitelist'] as $ext => $mimes) {
                $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $ext));
                if ($ext === '') {
                    continue;
                }
                if (is_string($mimes)) {
                    $mimes = [$mimes];
                }
                if (is_array($mimes)) {
                    $map[$ext] = array_values(array_unique(array_map('strtolower', $mimes)));
                }
            }
        }

        return $map;
    }
}

if (!function_exists('sp_media_library_skipped_extensions')) {
    function sp_media_library_skipped_extensions()
    {
        return ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phtm', 'phar', 'pl', 'py', 'jsp', 'asp', 'aspx', 'htm', 'html', 'shtml', 'sh', 'cgi', 'htaccess', 'htpasswd', 'exe', 'scr', 'dll', 'msi', 'vbs', 'bat', 'com', 'pif', 'cmd'];
    }
}

if (!function_exists('sp_media_bytes_from_ini')) {
    function sp_media_bytes_from_ini($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        $bytes = (float) $value;
        $unit = strtolower(substr($value, -1));
        if ($unit === 'g') {
            $bytes *= 1024 * 1024 * 1024;
        } elseif ($unit === 'm') {
            $bytes *= 1024 * 1024;
        } elseif ($unit === 'k') {
            $bytes *= 1024;
        }
        return (int) $bytes;
    }
}

if (!function_exists('sp_media_effective_upload_limit')) {
    function sp_media_effective_upload_limit()
    {
        $limits = [];
        $upload = sp_media_bytes_from_ini(ini_get('upload_max_filesize'));
        $post = sp_media_bytes_from_ini(ini_get('post_max_size'));
        if ($upload > 0) {
            $limits[] = $upload;
        }
        if ($post > 0) {
            $limits[] = $post;
        }
        if (isset($GLOBALS['sp_media_upload_max_bytes'])) {
            $app = (int) $GLOBALS['sp_media_upload_max_bytes'];
            if ($app > 0) {
                $limits[] = $app;
            }
        }
        return $limits ? min($limits) : 0;
    }
}

if (!function_exists('sp_media_upload_error_message')) {
    function sp_media_upload_error_message($code)
    {
        switch ((int) $code) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return wp_i18n('MEDIA_FILE_TOO_LARGE_PHP', 'The file exceeds the server upload limit.');
            case UPLOAD_ERR_PARTIAL:
                return wp_i18n('MEDIA_UPLOAD_PARTIAL', 'The file was only partially uploaded.');
            case UPLOAD_ERR_NO_FILE:
                return wp_i18n('MEDIA_NO_FILE', 'No file.');
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
            default:
                return wp_i18n('MEDIA_UPLOAD_ERROR', 'Error while uploading the file.');
        }
    }
}

if (!function_exists('sp_media_detect_mime')) {
    function sp_media_detect_mime($path)
    {
        if (function_exists('file_mime_type')) {
            $mime = @file_mime_type($path);
            if ($mime) {
                return strtolower(trim($mime));
            }
        }
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $path);
                @finfo_close($finfo);
                if ($mime) {
                    return strtolower(trim($mime));
                }
            }
        }
        if (function_exists('mime_content_type')) {
            $mime = @mime_content_type($path);
            if ($mime) {
                return strtolower(trim($mime));
            }
        }
        return '';
    }
}

if (!function_exists('sp_media_sanitize_svg')) {
    /**
     * Sanitize an uploaded SVG file in place.
     *
     * Removes scripts, event handlers, external references and other active
     * content. Returns false when the file is not a valid SVG or cannot be
     * sanitized safely.
     */
    function sp_media_sanitize_svg($path)
    {
        if (!class_exists('DOMDocument')) {
            return false;
        }

        $contents = @file_get_contents($path);
        if ($contents === false || trim($contents) === '' || stripos($contents, '<svg') === false) {
            return false;
        }
        // Reject DTD / entity declarations outright (XXE, billion laughs).
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $contents)) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;
        $loaded = $doc->loadXML($contents, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || !$doc->documentElement) {
            return false;
        }
        if (strtolower((string) $doc->documentElement->localName) !== 'svg') {
            return false;
        }

        // Remove XML processing instructions and doctype nodes.
        foreach (iterator_to_array($doc->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE || $node->nodeType === XML_DOCUMENT_TYPE_NODE) {
                $doc->removeChild($node);
            }
        }

        $blocked_tags = [
            'script', 'foreignobject', 'iframe', 'embed', 'object', 'link', 'meta',
            'handler', 'listener',
        ];

        // Remove comments and nested processing instructions.
        $xpath = new DOMXPath($doc);
        foreach (iterator_to_array($xpath->query('//comment() | //processing-instruction()')) as $node) {
            $node->parentNode->removeChild($node);
        }

        $animation_tags = ['animate', 'set', 'animatetransform', 'animatemotion', 'animatecolor'];

        $elements = [];
        foreach ($doc->getElementsByTagName('*') as $element) {
            $elements[] = $element;
        }

        foreach ($elements as $element) {
            $tag = strtolower((string) $element->localName);
            if (in_array($tag, $blocked_tags, true)) {
                if ($element->parentNode) {
                    $element->parentNode->removeChild($element);
                }
                continue;
            }

            // Animations are kept unless they could rewrite a link or event handler, or set a script URL.
            if (in_array($tag, $animation_tags, true)) {
                $target = trim($element->getAttribute('attributeName'));
                $values = '';
                foreach (['values', 'from', 'to', 'by'] as $key) {
                    $values .= ';' . $element->getAttribute($key);
                }
                $values = preg_replace('/[\x00-\x20]+/', '', $values);
                if (preg_match('/(^|:)\s*(href|src|base|on[a-z]+)$/i', $target)
                    || preg_match('/(javascript|vbscript|data):/i', $values)) {
                    $element->parentNode->removeChild($element);
                    continue;
                }
            }

            if ($tag === 'style') {
                $css = (string) $element->textContent;
                $css = preg_replace('/@import[^;]*(;|$)/i', '', $css);
                $css = preg_replace('/expression\s*\([^)]*\)/i', '', $css);
                $css = preg_replace('/(javascript|vbscript)\s*:/i', '', $css);
                $css = preg_replace('/-moz-binding\s*:[^;]*(;|$)/i', '', $css);
                $css = preg_replace('/behavior\s*:[^;]*(;|$)/i', '', $css);
                $css = preg_replace('/url\s*\((?!\s*[\'"]?\s*#)[^)]*\)/i', 'none', $css);
                while ($element->firstChild) {
                    $element->removeChild($element->firstChild);
                }
                $element->appendChild($doc->createTextNode($css));
                continue;
            }

            $attributes = [];
            foreach ($element->attributes as $attribute) {
                $attributes[] = $attribute;
            }

            foreach ($attributes as $attribute) {
                $name = strtolower((string) $attribute->nodeName);
                $local = strtolower((string) $attribute->localName);
                $value = (string) $attribute->nodeValue;

                if ($name === 'xml:base') {
                    $element->removeAttributeNode($attribute);
                    continue;
                }
                if (strpos($local, 'on') === 0) {
                    $element->removeAttributeNode($attribute);
                    continue;
                }
                if ($local === 'src' || $local === 'action' || $local === 'formaction' || $local === 'poster') {
                    $element->removeAttributeNode($attribute);
                    continue;
                }
                if ($local === 'href' || $name === 'xlink:href') {
                    $trimmed = trim($value);
                    if ($trimmed !== '' && $trimmed[0] !== '#') {
                        $is_safe_data_image = ($tag === 'image' && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $trimmed));
                        if (!$is_safe_data_image) {
                            $element->removeAttributeNode($attribute);
                        }
                    }
                    continue;
                }
                if ($local === 'style' && preg_match('/expression\s*\(|javascript\s*:|vbscript\s*:|@import|url\s*\((?!\s*[\'"]?\s*#)/i', $value)) {
                    $element->removeAttributeNode($attribute);
                    continue;
                }
                if (preg_match('/url\s*\((?!\s*[\'"]?\s*#)/i', $value)) {
                    // Block external resource references in presentation attributes.
                    $element->removeAttributeNode($attribute);
                }
            }
        }

        $sanitized = $doc->saveXML();
        if ($sanitized === false || stripos($sanitized, '<svg') === false) {
            return false;
        }

        return @file_put_contents($path, $sanitized, LOCK_EX) !== false;
    }
}

if (!function_exists('sp_media_normalize_files')) {
    function sp_media_normalize_files($files)
    {
        if (!is_array($files) || !isset($files['name'])) {
            return [];
        }
        if (!is_array($files['name'])) {
            return [$files];
        }
        $normalized = [];
        foreach ($files['name'] as $index => $name) {
            $normalized[] = [
                'name'     => $name,
                'type'     => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error'    => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $files['size'][$index] ?? 0,
            ];
        }
        return $normalized;
    }
}

if (!function_exists('sp_media_build_filename')) {
    function sp_media_build_filename($name, $ext)
    {
        $base = pathinfo((string) $name, PATHINFO_FILENAME);
        if (function_exists('to7bit')) {
            $base = to7bit($base);
        }
        $base = strtolower((string) $base);
        $base = preg_replace('/[^a-z0-9_-]+/', '-', $base);
        $base = trim((string) $base, '-_');
        if ($base === '') {
            $base = 'file';
        }
        $base = substr($base, 0, 80);
        $ext = strtolower(preg_replace('/[^a-z0-9]/', '', (string) $ext));
        return $base . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    }
}

if (!function_exists('sp_media_max_thumbnail_pixels')) {
    function sp_media_max_thumbnail_pixels()
    {
        $limit = isset($GLOBALS['sp_media_max_thumbnail_pixels']) ? (int) $GLOBALS['sp_media_max_thumbnail_pixels'] : 30000000;
        return $limit > 0 ? $limit : 30000000;
    }
}

if (!function_exists('sp_media_should_thumbnail')) {
    function sp_media_should_thumbnail($path)
    {
        $info = @getimagesize($path);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return false;
        }
        return ((int) $info[0] * (int) $info[1]) <= sp_media_max_thumbnail_pixels();
    }
}

if (!function_exists('sp_media_validate_upload')) {
    function sp_media_validate_upload($file, $kind = 'all')
    {
        $kind = in_array($kind, ['all', 'image', 'file'], true) ? $kind : 'all';
        if (!is_array($file) || !isset($file['error'], $file['name'], $file['tmp_name'])) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_NO_FILE', 'No file.')];
        }

        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => sp_media_upload_error_message($error)];
        }

        $name = (string) $file['name'];
        $tmp = (string) $file['tmp_name'];
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) pathinfo($name, PATHINFO_EXTENSION)));
        if ($ext === '') {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_TYPES', 'This file type is not allowed.')];
        }

        $forbidden = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phtm', 'phar', 'pl', 'py', 'jsp', 'asp', 'aspx', 'htm', 'html', 'shtml', 'sh', 'cgi', 'htaccess', 'htpasswd', 'exe', 'scr', 'dll', 'msi', 'vbs', 'bat', 'com', 'pif', 'cmd'];
        if (in_array($ext, $forbidden, true)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_TYPES', 'This file type is not allowed.')];
        }

        $image_ext = sp_media_library_image_extensions();
        $is_img = in_array($ext, $image_ext, true);

        if ($kind === 'image' && !$is_img) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_IMAGES', 'Only JPG, PNG, GIF and WebP images are allowed.')];
        }
        if (!in_array($ext, sp_media_upload_extensions(), true)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_TYPES', 'This file type is not allowed.')];
        }

        if (!is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_UPLOAD_ERROR', 'Error while uploading the file.')];
        }

        $size = (int) ($file['size'] ?? 0);
        if (isset($GLOBALS['sp_media_upload_max_bytes']) && (int) $GLOBALS['sp_media_upload_max_bytes'] > 0 && $size > (int) $GLOBALS['sp_media_upload_max_bytes']) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_FILE_TOO_LARGE_PHP', 'The file exceeds the server upload limit.')];
        }
        $effective_limit = sp_media_effective_upload_limit();
        if ($effective_limit > 0 && $size > $effective_limit) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_FILE_TOO_LARGE_PHP', 'The file exceeds the server upload limit.')];
        }

        if ($is_img) {
            if (!in_array($ext, ['ico', 'svg'], true) && function_exists('getimagesize') && !@getimagesize($tmp)) {
                return ['ok' => false, 'error' => wp_i18n('MEDIA_NOT_IMAGE', 'The file is not a valid image.')];
            }
        }

        $mime = sp_media_detect_mime($tmp);
        $mime_map = sp_media_upload_mime_whitelist();
        $allowed_mimes = isset($mime_map[$ext]) ? (array) $mime_map[$ext] : [];
        if ($is_img) {
            if ($mime === '' || ($allowed_mimes && !in_array($mime, $allowed_mimes, true))) {
                return ['ok' => false, 'error' => wp_i18n('MEDIA_NOT_IMAGE', 'The file is not a valid image.')];
            }
        } elseif ($mime !== '' && $allowed_mimes && !in_array($mime, $allowed_mimes, true)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_TYPES', 'This file type is not allowed.')];
        }

        if ($ext === 'svg' && !sp_media_sanitize_svg($tmp)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_SVG_UNSAFE', 'The SVG file contains unsafe content.')];
        }

        if (function_exists('validate_safe_file') && !validate_safe_file($tmp, $name)) {
            return ['ok' => false, 'error' => wp_i18n('MEDIA_ALLOWED_TYPES', 'This file type is not allowed.')];
        }

        return [
            'ok'       => true,
            'ext'      => $ext,
            'is_image' => $is_img,
            'mime'     => $mime,
            'size'     => $size,
        ];
    }
}

if (!function_exists('sp_media_library_site_url')) {
    function sp_media_library_site_url()
    {
        global $SITEURL;
        $url = !empty($SITEURL) ? rtrim((string) $SITEURL, '/') : '';
        if ($url === '') {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $url = $proto . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $url;
    }
}

if (!function_exists('sp_media_encode_subdir')) {
    /**
     * Encode a normalized subdirectory ("2026/events/") for use in a URL.
     */
    function sp_media_encode_subdir($subdir)
    {
        $subdir = sp_media_normalize_subdir($subdir);
        if ($subdir === '') {
            return '';
        }
        return implode('/', array_map('rawurlencode', explode('/', rtrim($subdir, '/')))) . '/';
    }
}

if (!function_exists('sp_media_library_public_url')) {
    function sp_media_library_public_url($file, $subdir = '')
    {
        return sp_media_library_site_url() . '/data/uploads/'
            . sp_media_encode_subdir($subdir) . rawurlencode((string) $file);
    }
}

if (!function_exists('sp_media_library_thumb_url')) {
    function sp_media_library_thumb_url($file, $subdir = '')
    {
        $thumb_name = 'thumbsm.' . (string) $file;
        $thumb_dir = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
        $thumb_dir .= sp_media_normalize_subdir($subdir);
        if (is_file($thumb_dir . $thumb_name)) {
            return sp_media_library_site_url() . '/data/thumbs/'
                . sp_media_encode_subdir($subdir) . rawurlencode($thumb_name)
                . '?v=' . (int) @filemtime($thumb_dir . $thumb_name);
        }
        return sp_media_library_public_url($file, $subdir);
    }
}

if (!function_exists('sp_media_upload_accept_attribute')) {
    function sp_media_upload_accept_attribute($include_images = true)
    {
        $extensions = sp_media_upload_extensions();
        if (!$include_images) {
            $extensions = array_values(array_diff($extensions, sp_media_library_image_extensions()));
        }
        return implode(',', array_map(function ($ext) {
            return '.' . $ext;
        }, $extensions));
    }
}

if (!function_exists('sp_media_meta_storage_file')) {
    function sp_media_meta_storage_file()
    {
        $dir = function_exists('sp_storage_dir')
            ? sp_storage_dir()
            : (defined('GSDATAOTHERPATH') ? GSDATAOTHERPATH . 'simplepress' : '');
        if ($dir === '') {
            return '';
        }
        if (function_exists('sp_private_dir')) {
            sp_private_dir($dir);
        }
        return rtrim($dir, '/') . '/media_meta.json';
    }
}

if (!function_exists('sp_media_meta_normalize_path')) {
    /**
     * Normalize a path relative to data/uploads/ (no leading slash, no "..").
     */
    function sp_media_meta_normalize_path($path)
    {
        if (!is_scalar($path)) {
            return '';
        }
        $path = str_replace('\\', '/', (string) $path);
        $parts = [];
        foreach (explode('/', $path) as $part) {
            $part = trim($part);
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }
}

if (!function_exists('sp_media_meta_blank')) {
    function sp_media_meta_blank()
    {
        return ['alt' => '', 'title' => '', 'description' => '', 'updated_at' => ''];
    }
}

if (!function_exists('sp_media_meta_all')) {
    /**
     * Return all media metadata keyed by the path relative to data/uploads/.
     */
    function sp_media_meta_all()
    {
        $out = [];
        $db = function_exists('wp_simple_get_db') ? wp_simple_get_db() : null;
        if ($db) {
            $res = @$db->query('SELECT file_path, alt, title, description, updated_at FROM media_meta');
            if ($res) {
                while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                    $key = sp_media_meta_normalize_path($row['file_path'] ?? '');
                    if ($key === '') {
                        continue;
                    }
                    $out[$key] = [
                        'alt' => (string) ($row['alt'] ?? ''),
                        'title' => (string) ($row['title'] ?? ''),
                        'description' => (string) ($row['description'] ?? ''),
                        'updated_at' => (string) ($row['updated_at'] ?? ''),
                    ];
                }
            }
            return $out;
        }

        $file = sp_media_meta_storage_file();
        $data = ($file !== '' && function_exists('sp_read_json')) ? sp_read_json($file, []) : [];
        if (!is_array($data)) {
            return $out;
        }
        foreach ($data as $path => $row) {
            $key = sp_media_meta_normalize_path($path);
            if ($key === '' || !is_array($row)) {
                continue;
            }
            $out[$key] = [
                'alt' => (string) ($row['alt'] ?? ''),
                'title' => (string) ($row['title'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('sp_media_meta_get')) {
    function sp_media_meta_get($path)
    {
        $path = sp_media_meta_normalize_path($path);
        if ($path === '') {
            return sp_media_meta_blank();
        }
        $all = sp_media_meta_all();
        return isset($all[$path]) ? $all[$path] : sp_media_meta_blank();
    }
}

if (!function_exists('sp_media_meta_sanitize_text')) {
    function sp_media_meta_sanitize_text($value, $limit)
    {
        $value = trim(strip_tags((string) $value));
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);
        if ($limit > 0) {
            $value = substr($value, 0, $limit);
        }
        return $value;
    }
}

if (!function_exists('sp_media_meta_set')) {
    /**
     * Save alt/title/description for a file. Empty values remove the metadata row.
     */
    function sp_media_meta_set($path, $alt, $title, $description)
    {
        $path = sp_media_meta_normalize_path($path);
        if ($path === '') {
            return false;
        }
        $alt = sp_media_meta_sanitize_text($alt, 255);
        $title = sp_media_meta_sanitize_text($title, 255);
        $description = sp_media_meta_sanitize_text($description, 2000);

        if ($alt === '' && $title === '' && $description === '') {
            sp_media_meta_delete($path);
            return sp_media_meta_blank();
        }

        $row = [
            'alt' => $alt,
            'title' => $title,
            'description' => $description,
            'updated_at' => gmdate('c'),
        ];

        $db = function_exists('wp_simple_get_db') ? wp_simple_get_db() : null;
        if ($db) {
            $stmt = $db->prepare('INSERT OR REPLACE INTO media_meta (file_path, alt, title, description, updated_at) VALUES (:p, :a, :t, :d, :u)');
            if (!$stmt) {
                return false;
            }
            $stmt->bindValue(':p', $path, SQLITE3_TEXT);
            $stmt->bindValue(':a', $row['alt'], SQLITE3_TEXT);
            $stmt->bindValue(':t', $row['title'], SQLITE3_TEXT);
            $stmt->bindValue(':d', $row['description'], SQLITE3_TEXT);
            $stmt->bindValue(':u', $row['updated_at'], SQLITE3_TEXT);
            if ($stmt->execute() === false) {
                return false;
            }
            return $row;
        }

        $file = sp_media_meta_storage_file();
        if ($file === '' || !function_exists('sp_write_json')) {
            return false;
        }
        $data = sp_read_json($file, []);
        if (!is_array($data)) {
            $data = [];
        }
        $data[$path] = $row;
        return sp_write_json($file, $data) ? $row : false;
    }
}

if (!function_exists('sp_media_meta_delete')) {
    function sp_media_meta_delete($path)
    {
        $path = sp_media_meta_normalize_path($path);
        if ($path === '') {
            return false;
        }
        $db = function_exists('wp_simple_get_db') ? wp_simple_get_db() : null;
        if ($db) {
            $stmt = $db->prepare('DELETE FROM media_meta WHERE file_path = :p');
            if ($stmt) {
                $stmt->bindValue(':p', $path, SQLITE3_TEXT);
                return $stmt->execute() !== false;
            }
            return false;
        }
        $file = sp_media_meta_storage_file();
        if ($file === '' || !function_exists('sp_write_json')) {
            return false;
        }
        $data = sp_read_json($file, []);
        if (!is_array($data)) {
            return false;
        }
        unset($data[$path]);
        return sp_write_json($file, $data);
    }
}

if (!function_exists('sp_media_meta_rename')) {
    function sp_media_meta_rename($oldPath, $newPath)
    {
        $oldPath = sp_media_meta_normalize_path($oldPath);
        $newPath = sp_media_meta_normalize_path($newPath);
        if ($oldPath === '' || $newPath === '' || $oldPath === $newPath) {
            return true;
        }
        $row = sp_media_meta_get($oldPath);
        if ($row['alt'] === '' && $row['title'] === '' && $row['description'] === '') {
            return true;
        }
        $saved = sp_media_meta_set($newPath, $row['alt'], $row['title'], $row['description']);
        if ($saved !== false) {
            sp_media_meta_delete($oldPath);
        }
        return $saved !== false;
    }
}

if (!function_exists('sp_media_meta_rename_folder')) {
    function sp_media_meta_rename_folder($oldFolderRel, $newFolderRel)
    {
        $oldPrefix = trim(sp_media_meta_normalize_path($oldFolderRel), '/');
        $newPrefix = trim(sp_media_meta_normalize_path($newFolderRel), '/');
        if ($oldPrefix === '' || $newPrefix === '' || $oldPrefix === $newPrefix) {
            return true;
        }
        $all = sp_media_meta_all();
        foreach ($all as $path => $row) {
            if ($path === $oldPrefix || strpos($path, $oldPrefix . '/') === 0) {
                $suffix = substr($path, strlen($oldPrefix));
                $updatedPath = $newPrefix . $suffix;
                sp_media_meta_rename($path, $updatedPath);
            }
        }
        return true;
    }
}

if (!function_exists('sp_media_usage')) {
    /**
     * Find pages and components that reference a media file by name.
     */
    function sp_media_usage($path)
    {
        $path = sp_media_meta_normalize_path($path);
        $needle = basename($path);
        $usage = [];
        if ($needle === '') {
            return $usage;
        }

        $pagesDir = defined('GSDATAPAGESPATH') ? GSDATAPAGESPATH : (defined('GSDATAOTHERPATH') ? GSDATAOTHERPATH : '');
        $pages = glob(rtrim($pagesDir, '/') . '/*.xml');
        if (is_array($pages)) {
            foreach ($pages as $file) {
                $xml = @simplexml_load_file($file);
                if (!$xml) {
                    continue;
                }
                $content = (string) ($xml->content ?? '');
                if ($content === '' || stripos($content, $needle) === false) {
                    continue;
                }
                $usage[] = [
                    'type' => 'page',
                    'title' => (string) ($xml->title ?? basename($file, '.xml')),
                    'url' => (string) ($xml->url ?? basename($file, '.xml')),
                ];
            }
        }

        $componentsFile = (defined('GSDATAOTHERPATH') ? GSDATAOTHERPATH : '') . 'components.xml';
        if (is_file($componentsFile)) {
            $xml = @simplexml_load_file($componentsFile);
            if ($xml && isset($xml->item)) {
                foreach ($xml->item as $item) {
                    if (stripos((string) ($item->value ?? ''), $needle) === false) {
                        continue;
                    }
                    $usage[] = [
                        'type' => 'component',
                        'title' => (string) ($item->title ?? $item->slug ?? ''),
                        'url' => '',
                    ];
                }
            }
        }

        return $usage;
    }
}

if (!function_exists('sp_media_library_thumb_budget')) {
    /**
     * Limit how many thumbnails a single request may generate, so listing a
     * large library never blocks the AJAX response for too long.
     */
    function sp_media_library_thumb_budget($reset = false)
    {
        static $remaining = null;
        if ($reset || $remaining === null) {
            $remaining = 8;
        }
        if ($remaining <= 0) {
            return false;
        }
        $remaining--;
        return true;
    }
}

if (!function_exists('sp_media_library_collect')) {
    /**
     * Walk data/uploads/ recursively and return every media file, including
     * files stored in subfolders created by the GetSimple upload page.
     */
    function sp_media_library_collect($kind = 'all', $max_depth = 6)
    {
        $kind = in_array($kind, ['all', 'image', 'file'], true) ? $kind : 'all';
        $upload_path = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
        $thumb_path = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
        $image_ext = sp_media_library_image_extensions();
        $thumb_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $skip_ext = sp_media_library_skipped_extensions();
        $meta = sp_media_meta_all();
        $files = [];

        if (!is_dir($upload_path)) {
            return $files;
        }

        $walk = function ($dir, $rel, $depth) use (&$walk, &$files, $meta, $kind, $max_depth, $upload_path, $thumb_path, $image_ext, $thumb_ext, $skip_ext) {
            $scan = @scandir($dir);
            if (!$scan) {
                return;
            }
            foreach ($scan as $entry) {
                if ($entry === '' || $entry === '.' || $entry === '..') {
                    continue;
                }
                if ($entry === '.htaccess' || $entry === 'index.php' || $entry === 'index.html') {
                    continue;
                }
                // Never expose hidden files.
                if ($entry[0] === '.') {
                    continue;
                }
                $full = rtrim($dir, '/') . '/' . $entry;
                // Do not follow symlinks (they could escape the uploads dir).
                if (is_link($full)) {
                    continue;
                }
                if (is_dir($full)) {
                    if (strtolower($entry) === 'simplepress') {
                        continue;
                    }
                    if ($depth < $max_depth) {
                        $walk($full, $rel . $entry . '/', $depth + 1);
                    }
                    continue;
                }
                if (preg_match('/[<>"\']/', $entry)) {
                    continue;
                }
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (in_array($ext, $skip_ext, true)) {
                    continue;
                }
                $is_img = in_array($ext, $image_ext, true);
                if ($kind === 'image' && !$is_img) {
                    continue;
                }
                if ($kind === 'file' && $is_img) {
                    continue;
                }
                $mtime = (int) @filemtime($full);
                $thumb_url = sp_media_library_public_url($entry, $rel);
                if ($is_img && in_array($ext, $thumb_ext, true) && sp_media_should_thumbnail($full)) {
                    $thumb_file = $thumb_path . $rel . 'thumbsm.' . $entry;
                    $thumb_stale = !file_exists($thumb_file)
                        || (int) @filemtime($thumb_file) < $mtime;
                    if ($thumb_stale && sp_media_library_thumb_budget()) {
                        wp_simple_generate_thumbnail($entry, true, $rel);
                    }
                    if (file_exists($thumb_file)) {
                        $thumb_url = sp_media_library_thumb_url($entry, $rel);
                    } else {
                        $thumb_url .= '?v=' . $mtime;
                    }
                }
                $fsize = @filesize($full);
                $relPath = $rel . $entry;
                $metaRow = isset($meta[$relPath]) ? $meta[$relPath] : [];
                $files[] = [
                    'name' => $entry,
                    'path' => $rel,
                    'display' => $relPath,
                    'url' => sp_media_library_public_url($entry, $rel),
                    'thumb' => $thumb_url,
                    'type' => $is_img ? 'image' : 'file',
                    'kind' => $is_img ? 'image' : 'file',
                    'ext' => $ext,
                    'size' => $fsize ? round($fsize / 1024, 1) . ' KB' : '0 KB',
                    'mtime' => $mtime,
                    'alt' => !empty($metaRow['alt']) ? $metaRow['alt'] : $entry,
                    'title' => (string) ($metaRow['title'] ?? ''),
                    'description' => (string) ($metaRow['description'] ?? ''),
                ];
            }
        };

        $walk($upload_path, '', 0);

        usort($files, function ($a, $b) {
            $path = strcasecmp((string) $a['path'], (string) $b['path']);
            if ($path !== 0) {
                return $path;
            }
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $files;
    }
}

if (!function_exists('sp_media_library_query')) {
    /**
     * Paginated media list: files from the uploads root and all subfolders.
     * When $focus matches a file name, that file is placed first (used to
     * auto-select a freshly uploaded file even in a large library).
     */
    function sp_media_library_query($kind = 'all', $limit = 0, $offset = 0, $focus = '')
    {
        $files = sp_media_library_collect($kind);
        $focus = trim((string) $focus);
        if ($focus !== '') {
            usort($files, function ($a, $b) use ($focus) {
                $aFocus = ((string) $a['name'] === $focus) ? 0 : 1;
                $bFocus = ((string) $b['name'] === $focus) ? 0 : 1;
                if ($aFocus !== $bFocus) {
                    return $aFocus - $bFocus;
                }
                $path = strcasecmp((string) $a['path'], (string) $b['path']);
                if ($path !== 0) {
                    return $path;
                }
                return strcasecmp((string) $a['name'], (string) $b['name']);
            });
        }
        $total = count($files);
        $limit = (int) $limit;
        $offset = max(0, (int) $offset);
        if ($limit > 0) {
            $files = array_slice($files, $offset, $limit);
        }
        return [
            'files' => array_values($files),
            'total' => $total,
            'offset' => $offset,
        ];
    }
}

if (!function_exists('sp_media_library_files')) {
    /**
     * Backwards-compatible helper: every file, optionally filtered by kind.
     */
    function sp_media_library_files($kind = 'all')
    {
        $result = sp_media_library_query($kind);
        return $result['files'];
    }
}

if (!function_exists('sp_media_library_upload')) {
    function sp_media_library_upload($file, $kind = 'all')
    {
        $check = sp_media_validate_upload($file, $kind);
        if (empty($check['ok'])) {
            return ['error' => $check['error']];
        }

        $upload_path = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
        $thumb_path = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
        $ext = $check['ext'];
        $is_img = !empty($check['is_image']);
        $thumb_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (!is_dir($upload_path)) {
            @mkdir($upload_path, 0755, true);
        }

        $final_name = sp_media_build_filename($file['name'], $ext);
        $target = $upload_path . $final_name;
        if (function_exists('sp_path_within') && !sp_path_within(dirname($target), $upload_path, true)) {
            return ['error' => wp_i18n('MEDIA_BAD_NAME', 'Invalid file name.')];
        }
        if (!move_uploaded_file($file['tmp_name'], $target)) {
            return ['error' => wp_i18n('MEDIA_SAVE_FAILED_MSG', 'Could not save the file.')];
        }
        @chmod($target, 0644);
        if (function_exists('sp_log')) {
            sp_log('media_upload', $final_name);
        }

        $thumb_url = sp_media_library_public_url($final_name);
        if ($is_img && in_array($ext, $thumb_ext, true) && sp_media_should_thumbnail($target)) {
            wp_simple_generate_thumbnail($final_name, true);
            $thumb_url = sp_media_library_thumb_url($final_name);
        }

        return [
            'file' => [
                'name' => $final_name,
                'path' => '',
                'display' => $final_name,
                'alt' => $final_name,
                'title' => '',
                'description' => '',
                'url' => sp_media_library_public_url($final_name),
                'thumb' => $thumb_url,
                'type' => $is_img ? 'image' : 'file',
                'kind' => $is_img ? 'image' : 'file',
                'ext' => $ext,
                'size' => round((int) ($file['size'] ?? 0) / 1024, 1) . ' KB',
            ],
        ];
    }
}

# ==============================================================================
# 2. AJAX ENDPOINTS: LISTA, ASYNCHRONICZNY UPLOAD, ZAPIS JAKO EDYTOWANY PLIK
# ==============================================================================
if (!function_exists('wp_simple_media_ajax_handlers')) {
    function wp_simple_media_ajax_handlers() {
        if (is_frontend()) {
            if (isset($_GET['action']) && strpos((string) $_GET['action'], 'wp_simple_') === 0) {
                sp_json(['status' => 'error', 'message' => wp_i18n('ERROR_AUTH', 'Authentication required.')], 403);
            }
            return;
        }
        // A. Pobieranie listy plików JSON
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_list') {
            sp_require_authenticated(true);
            @ini_set('display_errors', '0');
            while (ob_get_level()) { @ob_end_clean(); }
            header('Content-Type: application/json; charset=utf-8');

            $kind = (isset($_GET['kind']) && in_array($_GET['kind'], ['all', 'image', 'file'], true))
                ? (string) $_GET['kind']
                : 'all';
            $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
            $limit = max(0, min(500, $limit));
            $offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;
            $focus = isset($_GET['focus']) && is_string($_GET['focus']) ? basename($_GET['focus']) : '';

            if (isset($_GET['regenerate_thumbs'])) {
                sp_media_library_thumb_budget(true);
            }

            $result = sp_media_library_query($kind, $limit, $offset, $focus);
            echo json_encode([
                'files' => $result['files'],
                'total' => $result['total'],
                'offset' => $result['offset'],
                'has_more' => ($result['offset'] + count($result['files'])) < $result['total'],
            ]);
            exit;
        }

        // B. Asynchroniczny upload
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_async_upload') {
            @ini_set('display_errors', '0');
            while (ob_get_level()) { @ob_end_clean(); }
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }

            $post_limit = sp_media_bytes_from_ini(ini_get('post_max_size'));
            $content_length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($post_limit > 0 && $content_length > $post_limit && empty($_FILES)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_UPLOAD_POST_LIMIT', 'The upload is larger than the server POST limit.')], 413);
            }
            if (!isset($_FILES['file'])) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_NO_FILE', 'No file.')], 400);
            }

            $upload_path = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $thumb_path  = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';

            $sub_dir = sp_media_normalize_subdir($_POST['path'] ?? '');
            $target_dir = $upload_path . $sub_dir;
            if ($sub_dir !== '' && (!is_dir($target_dir) || !sp_path_within($target_dir, $upload_path, true))) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER', 'The selected folder does not exist.')], 400);
            }
            $sub_dir_url = $sub_dir !== '' ? implode('/', array_map('rawurlencode', explode('/', rtrim($sub_dir, '/')))) . '/' : '';
            if (!is_dir($target_dir)) {
                @mkdir($target_dir, 0755, true);
            }

            $files = sp_media_normalize_files($_FILES['file']);
            if (!$files) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_NO_FILE', 'No file.')], 400);
            }

            $thumb_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $saved = [];
            $errors = [];
            $event_files = [];

            foreach ($files as $file) {
                $check = sp_media_validate_upload($file, 'all');
                if (empty($check['ok'])) {
                    $errors[] = [
                        'name' => (string) ($file['name'] ?? ''),
                        'message' => $check['error'],
                    ];
                    continue;
                }

                $ext = $check['ext'];
                $is_img = !empty($check['is_image']);
                $final_name = sp_media_build_filename($file['name'], $ext);
                $target = $target_dir . $final_name;

                if (!sp_path_within(dirname($target), $target_dir, true)) {
                    $errors[] = [
                        'name' => (string) $file['name'],
                        'message' => wp_i18n('MEDIA_BAD_NAME', 'Invalid file name.'),
                    ];
                    continue;
                }

                if (!move_uploaded_file($file['tmp_name'], $target)) {
                    $errors[] = [
                        'name' => (string) $file['name'],
                        'message' => wp_i18n('MEDIA_SAVE_FILE_ERROR', 'Error saving the file'),
                    ];
                    continue;
                }

                @chmod($target, 0644);
                if (function_exists('sp_log')) {
                    sp_log('media_upload', $sub_dir . $final_name);
                }

                $thumb_url = sp_media_library_site_url() . '/data/uploads/' . $sub_dir_url . rawurlencode($final_name);
                if ($is_img && in_array($ext, $thumb_ext, true) && sp_media_should_thumbnail($target)) {
                    wp_simple_generate_thumbnail($final_name, true, $sub_dir);
                    if (file_exists($thumb_path . $sub_dir . 'thumbsm.' . $final_name)) {
                        $thumb_url = sp_media_library_site_url() . '/data/thumbs/' . $sub_dir_url . rawurlencode('thumbsm.' . $final_name) . '?v=' . time();
                    }
                }

                $saved[] = [
                    'name'  => $final_name,
                    'path'  => $sub_dir,
                    'display' => $sub_dir . $final_name,
                    'alt'   => $final_name,
                    'title' => '',
                    'description' => '',
                    'url'   => sp_media_library_site_url() . '/data/uploads/' . $sub_dir_url . rawurlencode($final_name),
                    'thumb' => $thumb_url,
                    'type'  => $is_img ? 'image' : 'file',
                    'ext'   => $ext,
                    'size'  => round((int) ($file['size'] ?? 0) / 1024, 1) . ' KB',
                ];
                $event_files[] = [
                    'name'     => $final_name,
                    'path'     => $sub_dir,
                    'original' => isset($file['name']) ? (string) $file['name'] : '',
                ];
            }

            if (empty($saved)) {
                sp_json([
                    'status' => 'error',
                    'message' => !empty($errors) ? $errors[0]['message'] : wp_i18n('MEDIA_SAVE_FILE_ERROR', 'Error saving the file'),
                    'errors' => $errors,
                ], 400);
            }

            $GLOBALS['sp_media_event'] = ['files' => $event_files];
            exec_action('simplepress-media-uploaded');

            sp_json([
                'status' => 'success',
                'file' => $saved[0],
                'files' => $saved,
                'errors' => $errors,
            ]);
        }

        // C. Zapis zedytowanej grafiki jako NOWY EDYTOWANY PLIK
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_save_crop') {
            @ini_set('display_errors', '0');
            while (ob_get_level()) { @ob_end_clean(); }
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_crop', $_SERVER['HTTP_X_SIMPLEPRESS_NONCE'] ?? ($_POST['sp_nonce'] ?? ''))) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }

            $data = json_decode(file_get_contents('php://input'), true);
            if (!$data || empty($data['image']) || empty($data['filename'])) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_DATA', 'Invalid data')], 400);
            }

            $base_upload_path = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $sub_dir = sp_media_normalize_subdir($data['path'] ?? '');
            $upload_path = $base_upload_path . $sub_dir;
            if ($sub_dir !== '' && (!is_dir($upload_path) || !sp_path_within($upload_path, $base_upload_path, true))) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER', 'The selected folder does not exist.')], 400);
            }
            $original_name = sp_safe_basename($data['filename']);
            $ext = strtolower(pathinfo((string) $original_name, PATHINFO_EXTENSION));
            if (!$original_name || !in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FILE', 'Invalid file.')], 400);
            }
            $source = $upload_path . $original_name;
            if (!is_file($source) || !sp_path_within($source, $base_upload_path, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SOURCE_MISSING', 'Source file does not exist.')], 404);
            }
            $img_parts = explode(';base64,', $data['image']);
            if (count($img_parts) < 2) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FORMAT', 'Invalid data format')], 400);
            }
            $binary = base64_decode($img_parts[1], true);
            $image = $binary !== false ? @imagecreatefromstring($binary) : false;
            if (!$image) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_IMAGE', 'Invalid image data.')], 400);
            }
            $base_name = pathinfo($original_name, PATHINFO_FILENAME);
            $new_name = $base_name . '-edited-' . bin2hex(random_bytes(4)) . '.jpg';
            $target = $upload_path . $new_name;
            $saved = @imagejpeg($image, $target, 92);
            imagedestroy($image);
            if ($saved && sp_path_within($target, $base_upload_path, true)) {
                @chmod($target, 0644);
                wp_simple_generate_thumbnail($new_name, true, $sub_dir);
                sp_log('media_crop', $new_name);
                sp_json(['status' => 'success', 'new_filename' => $new_name]);
            }
            sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SAVE_NEW_ERROR', 'Could not save the new file.')], 500);
        }

        // D. Metadane pliku + informacja, gdzie jest użyty.
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_usage') {
            sp_require_authenticated(true);
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $path = sp_media_meta_normalize_path($_GET['path'] ?? '');
            $full = $base . $path;
            if ($path === '' || !is_file($full) || !sp_path_within($full, $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SOURCE_MISSING', 'Source file does not exist.')], 404);
            }
            $meta = sp_media_meta_get($path);
            sp_json([
                'status' => 'success',
                'meta' => $meta,
                'usage' => sp_media_usage($path),
            ]);
        }

        // E. Zapis alt/title/description.
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_meta') {
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $path = sp_media_meta_normalize_path($_POST['path'] ?? '');
            $full = $base . $path;
            if ($path === '' || !is_file($full) || !sp_path_within($full, $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SOURCE_MISSING', 'Source file does not exist.')], 404);
            }
            $saved = sp_media_meta_set(
                $path,
                $_POST['alt'] ?? '',
                $_POST['title'] ?? '',
                $_POST['description'] ?? ''
            );
            if ($saved === false) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_META_ERROR', 'Could not save details.')], 500);
            }
            sp_log('media_meta', $path);
            sp_json(['status' => 'success', 'meta' => $saved]);
        }

        // F. Podmiana pliku z zachowaniem nazwy i URL-a.
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_replace') {
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $path = sp_media_meta_normalize_path($_POST['path'] ?? '');
            $full = $base . $path;
            if ($path === '' || !is_file($full) || !sp_path_within($full, $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SOURCE_MISSING', 'Source file does not exist.')], 404);
            }
            if (!isset($_FILES['file'])) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_NO_FILE', 'No file.')], 400);
            }
            $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            $check = sp_media_validate_upload($_FILES['file'], 'all');
            if (empty($check['ok'])) {
                sp_json(['status' => 'error', 'message' => $check['error']], 400);
            }
            if (strtolower((string) $check['ext']) !== $ext) {
                sp_json(['status' => 'error', 'message' => sprintf(wp_i18n('MEDIA_REPLACE_EXT', 'The replacement file must have the same extension (.%s).'), $ext)], 400);
            }
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $full)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_REPLACE_ERROR', 'Could not replace the file.')], 500);
            }
            @chmod($full, 0644);
            $dirRel = dirname($path);
            $dirRel = ($dirRel === '.' || $dirRel === '') ? '' : $dirRel . '/';
            wp_simple_generate_thumbnail(basename($path), true, $dirRel);
            sp_log('media_replace', $path);
            sp_json(['status' => 'success', 'file' => [
                'name' => basename($path),
                'path' => $dirRel,
                'display' => $path,
                'url' => sp_media_library_public_url(basename($path), $dirRel),
                'thumb' => sp_media_library_thumb_url(basename($path), $dirRel),
            ]]);
        }

        // G. Zmiana nazwy pliku (bez aktualizacji odnośników w treści).
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_rename') {
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $thumbs = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
            $path = sp_media_meta_normalize_path($_POST['path'] ?? '');
            $full = $base . $path;
            if ($path === '' || !is_file($full) || !sp_path_within($full, $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_SOURCE_MISSING', 'Source file does not exist.')], 404);
            }

            $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === '' || !preg_match('/^[a-z0-9]+$/', $ext)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FILE', 'Invalid file.')], 400);
            }
            $newBase = pathinfo((string) ($_POST['name'] ?? ''), PATHINFO_FILENAME);
            if (function_exists('to7bit')) {
                $newBase = to7bit($newBase);
            }
            $newBase = strtolower((string) $newBase);
            $newBase = preg_replace('/[^a-z0-9_-]+/', '-', $newBase);
            $newBase = trim((string) $newBase, '-_');
            $newBase = substr($newBase, 0, 80);
            if ($newBase === '') {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NAME', 'Invalid file name.')], 400);
            }

            $dirRel = dirname($path);
            $dirRel = ($dirRel === '.' || $dirRel === '') ? '' : $dirRel . '/';
            $newName = $newBase . '.' . $ext;
            $newRel = $dirRel . $newName;
            $newFull = $base . $newRel;
            if (!sp_path_within(dirname($newFull), $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER', 'The selected folder does not exist.')], 400);
            }
            if ($newRel === $path) {
                sp_json(['status' => 'success', 'file' => [
                    'name' => basename($path),
                    'path' => $dirRel,
                    'display' => $path,
                    'url' => sp_media_library_public_url(basename($path), $dirRel),
                    'thumb' => sp_media_library_thumb_url(basename($path), $dirRel),
                ]]);
            }
            if (is_file($newFull)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_FILE_EXISTS', 'A file with this name already exists.')], 409);
            }
            if (!@rename($full, $newFull)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_RENAME_ERROR', 'Could not rename the file.')], 500);
            }
            @chmod($newFull, 0644);

            $oldThumb = $thumbs . $dirRel . 'thumbsm.' . basename($path);
            $newThumb = $thumbs . $dirRel . 'thumbsm.' . $newName;
            if (is_file($oldThumb)) {
                @rename($oldThumb, $newThumb);
            } elseif (sp_media_should_thumbnail($newFull)) {
                wp_simple_generate_thumbnail($newName, true, $dirRel);
            }

            sp_media_meta_rename($path, $newRel);
            sp_log('media_rename', $path . ' -> ' . $newRel);
            $GLOBALS['sp_media_event'] = ['from' => $path, 'to' => $newRel, 'type' => 'file'];
            exec_action('simplepress-media-renamed');

            sp_json(['status' => 'success', 'file' => [
                'name' => $newName,
                'path' => $dirRel,
                'display' => $newRel,
                'url' => sp_media_library_public_url($newName, $dirRel),
                'thumb' => sp_media_library_thumb_url($newName, $dirRel),
            ]]);
        }

        // G2. Zmiana nazwy folderu (wraz z miniaturami i metadanymi).
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_rename_folder') {
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $thumbs = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
            $path = sp_media_meta_normalize_path($_POST['path'] ?? '');
            $full = $base . $path;
            $oldFolderName = basename($path);
            if ($path === '' || $oldFolderName === '' || strtolower($oldFolderName) === 'simplepress'
                || !is_dir($full) || is_link($full) || !sp_path_within($full, $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER', 'The selected folder does not exist.')], 404);
            }

            $newName = trim((string) ($_POST['name'] ?? ''));
            if (function_exists('to7bit')) {
                $newName = to7bit($newName);
            }
            $newName = strtolower((string) $newName);
            $newName = preg_replace('/[^a-z0-9_-]+/', '-', $newName);
            $newName = trim((string) $newName, '-_');
            $newName = substr($newName, 0, 80);
            if ($newName === '' || $newName === 'simplepress') {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER_NAME', 'Invalid folder name.')], 400);
            }

            $parentRel = dirname($path);
            $parentRel = ($parentRel === '.' || $parentRel === '') ? '' : $parentRel . '/';
            $newRel = $parentRel . $newName;
            $newFull = $base . $newRel;
            if (!sp_path_within(dirname($newFull), $base, true)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_FOLDER', 'The selected folder does not exist.')], 400);
            }
            if ($newRel === $path) {
                sp_json(['status' => 'success', 'folder' => ['name' => $newName, 'path' => $newRel]]);
            }
            if (file_exists($newFull)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_FOLDER_EXISTS', 'A folder with this name already exists.')], 409);
            }
            if (!@rename($full, $newFull)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_RENAME_FOLDER_ERROR', 'Could not rename the folder.')], 500);
            }

            $oldThumbDir = $thumbs . $path;
            $newThumbDir = $thumbs . $newRel;
            if (is_dir($oldThumbDir) && !file_exists($newThumbDir)) {
                @rename($oldThumbDir, $newThumbDir);
            }

            sp_media_meta_rename_folder($path, $newRel);
            sp_log('media_folder_rename', $path . ' -> ' . $newRel);
            $GLOBALS['sp_media_event'] = ['from' => $path, 'to' => $newRel, 'type' => 'folder'];
            exec_action('simplepress-media-renamed');

            sp_json(['status' => 'success', 'folder' => ['name' => $newName, 'path' => $newRel]]);
        }

        // H. Usuwanie wielu plików.
        if (isset($_GET['action']) && $_GET['action'] === 'wp_simple_media_delete') {
            sp_require_authenticated(true);
            if (!sp_verify_nonce('media_upload', $_POST['sp_nonce'] ?? '')) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_BAD_NONCE', 'Invalid security token.')], 403);
            }
            $base = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
            $thumbs = defined('GSTHUMBNAILPATH') ? GSTHUMBNAILPATH : GSROOTPATH . 'data/thumbs/';
            $paths = $_POST['paths'] ?? [];
            if (is_string($paths)) {
                $decoded = json_decode($paths, true);
                $paths = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($paths) || empty($paths)) {
                sp_json(['status' => 'error', 'message' => wp_i18n('MEDIA_NO_FILE', 'No file.')], 400);
            }
            $paths = array_slice($paths, 0, 100);
            $deleted = 0;
            $errors = [];
            foreach ($paths as $rawPath) {
                $path = sp_media_meta_normalize_path($rawPath);
                $full = $base . $path;
                $name = basename($path);
                if ($path === '' || $name === '' || $name === '.htaccess' || $name === 'index.php'
                    || !is_file($full) || !sp_path_within($full, $base, true)) {
                    $errors[] = (string) $rawPath;
                    continue;
                }
                if (!@unlink($full)) {
                    $errors[] = $path;
                    continue;
                }
                $dirRel = dirname($path);
                $dirRel = ($dirRel === '.' || $dirRel === '') ? '' : $dirRel . '/';
                $thumb = $thumbs . $dirRel . 'thumbsm.' . $name;
                if (is_file($thumb)) {
                    @unlink($thumb);
                }
                sp_media_meta_delete($path);
                $deleted++;
            }
            sp_log('media_delete', $deleted . ' file(s)');
            $GLOBALS['sp_media_event'] = ['paths' => $paths, 'errors' => $errors];
            exec_action('simplepress-media-deleted');
            sp_json([
                'status' => empty($errors) ? 'success' : 'partial',
                'deleted' => $deleted,
                'errors' => $errors,
            ]);
        }
    }
    add_action('common', 'wp_simple_media_ajax_handlers');
    add_action('load-common', 'wp_simple_media_ajax_handlers');
}

# ==============================================================================
# 3. STYLE CSS DLA INTERFEJSU
# ==============================================================================
if (!function_exists('wp_simple_media_universal_styles')) {
    function wp_simple_media_universal_styles() {
        ?>
        <link rel="stylesheet" href="<?php echo sp_e(sp_plugin_url("lib/cropper/cropper.min.css")); ?>"/>
        <script src="<?php echo sp_e(sp_plugin_url("lib/cropper/cropper.min.js")); ?>"></script>
        <style>
            body#upload.wp-media-ready #imageTable,
            body#upload.wp-media-ready .edit-nav,
            body#upload.wp-media-ready #file_load,
            body#upload.wp-media-ready .main > h3.floated,
            body#upload.wp-media-ready #sb_filesize { display: none !important; }

            #wp-media-library .wp-media-card.wp-hidden,
            .wp-media-card.wp-hidden {
                display: none !important;
            }

            .wp-sidebar-card {
                background: var(--wp-card-bg);
                border: 1px solid var(--wp-border, var(--wp-border));
                border-radius: 6px;
                padding: 16px;
                margin-bottom: 18px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            }
            .wp-sidebar-dropzone {
                border: 2px dashed var(--wp-blue);
                border-radius: 6px;
                padding: 24px 12px;
                text-align: center;
                background: var(--wp-blue-soft);
                cursor: pointer;
                transition: all 0.2s ease;
            }
            .wp-sidebar-dropzone:hover, .wp-sidebar-dropzone.dragover {
                border-color: var(--wp-blue-hover);
                background: var(--wp-blue-soft);
            }
            .wp-sidebar-dropzone .icon-wrap {
                display: flex;
                justify-content: center;
                margin-bottom: 8px;
                color: var(--wp-blue);
            }
            .wp-sidebar-dropzone p {
                margin: 0;
                font-size: 13px;
                font-weight: 600;
                color: var(--wp-text-strong);
            }
            .wp-sidebar-dropzone span {
                font-size: 11px;
                color: var(--wp-text-muted);
            }
            .wp-side-progress-wrap {
                height: 6px;
                background: var(--wp-border);
                border-radius: 3px;
                margin-top: 12px;
                overflow: hidden;
                display: none;
            }
            .wp-side-progress-bar {
                height: 100%;
                width: 0%;
                background: var(--wp-blue);
                transition: width 0.15s;
            }

            .wp-filter-group {
                display: flex;
                flex-direction: column;
                gap: 6px;
                margin-top: 10px;
            }
            .wp-side-filter-btn {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 9px 12px;
                border-radius: 5px;
                color: var(--wp-text);
                text-decoration: none !important;
                font-size: 13px;
                font-weight: 500;
                background: var(--wp-surface-alt);
                border: 1px solid var(--wp-border);
                transition: all 0.15s ease;
                cursor: pointer;
            }
            .wp-side-filter-btn .btn-inner {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .wp-side-filter-btn svg {
                fill: currentColor;
                flex-shrink: 0;
            }
            .wp-side-filter-btn:hover {
                background: var(--wp-content-bg);
                border-color: var(--wp-border);
            }
            .wp-side-filter-btn.active {
                background: var(--wp-blue);
                border-color: var(--wp-blue);
                color: var(--wp-on-accent) !important;
                font-weight: 600;
            }
            .wp-side-filter-btn .count-badge {
                background: var(--wp-card-bg);
                color: var(--wp-text-muted);
                font-size: 11px;
                font-weight: 600;
                padding: 2px 7px;
                border-radius: 10px;
                border: 1px solid var(--wp-border);
            }
            .wp-side-filter-btn.active .count-badge {
                background: rgba(255,255,255,0.25);
                color: var(--wp-on-accent);
                border: none;
            }

            .wp-media-toolbar {
                display: flex !important;
                justify-content: space-between;
                align-items: center;
                background: var(--wp-card-bg) !important;
                padding: 12px 16px !important;
                border: 1px solid var(--wp-border, var(--wp-border)) !important;
                border-radius: 6px !important;
                margin-bottom: 18px !important;
                box-shadow: 0 1px 2px rgba(0,0,0,0.04) !important;
            }
            .wp-media-search-input {
                padding: 7px 12px !important;
                border: 1px solid var(--wp-input-border) !important;
                border-radius: 4px !important;
                width: 250px !important;
                font-size: 13px !important;
            }

            .wp-media-grid {
                display: grid !important;
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)) !important;
                gap: 15px !important;
                margin-bottom: 25px !important;
            }
            .wp-media-card {
                background: var(--wp-card-bg);
                border: 1px solid var(--wp-border, var(--wp-border));
                border-radius: 6px;
                padding: 8px;
                display: flex;
                flex-direction: column;
                align-items: center;
                text-align: center;
                box-shadow: 0 1px 2px rgba(0,0,0,0.03);
                transition: border-color 0.15s, box-shadow 0.15s;
                position: relative;
            }
            .wp-media-card:hover {
                border-color: var(--wp-blue);
                box-shadow: 0 4px 10px rgba(0,0,0,0.08);
            }
            .wp-media-check {
                position: absolute;
                top: 8px;
                left: 8px;
                z-index: 4;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 2px 4px;
                background: rgba(255,255,255,0.95);
                border: 1px solid var(--wp-border);
                border-radius: 4px;
                box-shadow: 0 1px 2px rgba(0,0,0,0.12);
            }
            .wp-bulk-bar {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 8px 12px;
                margin: 0 0 12px;
                background: var(--wp-surface-alt);
                border: 1px solid var(--wp-border);
                border-radius: 4px;
                font-size: 12px;
            }
            .wp-bulk-bar .button {
                margin-left: auto;
            }
            .wp-media-thumb-link {
                display: block;
                width: 100%;
                cursor: zoom-in;
                text-decoration: none;
            }
            .wp-media-thumb {
                width: 100% !important;
                height: 105px !important;
                object-fit: cover !important;
                border-radius: 4px !important;
                background: var(--wp-content-bg) !important;
                display: block;
                transition: opacity 0.15s;
            }
            .wp-media-thumb:hover {
                opacity: 0.92;
            }
            .wp-media-icon {
                width: 100% !important;
                height: 105px !important;
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                background: var(--wp-surface-alt) !important;
                font-weight: 700 !important;
                color: var(--wp-text-muted) !important;
                font-size: 14px !important;
                text-transform: uppercase !important;
                border-radius: 4px !important;
            }
            .wp-media-title {
                font-size: 11px !important;
                margin-top: 8px !important;
                word-break: break-all !important;
                line-height: 1.3 !important;
                color: var(--wp-text-strong) !important;
                max-height: 28px !important;
                overflow: hidden !important;
                width: 100%;
            }
            
            .wp-media-actions {
                margin-top: 8px !important;
                display: flex !important;
                flex-wrap: wrap;
                justify-content: center;
                align-items: center;
                gap: 4px !important;
                width: 100%;
                padding-top: 6px;
                border-top: 1px solid var(--wp-border-light);
            }
            .wp-media-folder,
            .wp-media-folder .wp-folder-link,
            .wp-media-folder .wp-media-icon,
            .wp-media-folder .wp-media-title a {
                cursor: pointer !important;
            }
            .wp-media-folder .wp-media-icon {
                background: var(--wp-warning-soft, var(--wp-surface-alt)) !important;
            }
            .wp-media-folder .wp-media-icon svg {
                width: 54px !important;
                height: 54px !important;
                fill: var(--wp-warning-strong, #dba617) !important;
            }
            .wp-media-folder .wp-media-title a {
                color: inherit !important;
                text-decoration: none !important;
            }
            .wp-media-folder .wp-media-title a:hover {
                color: var(--wp-blue) !important;
            }
            .wp-folder-items {
                display: block;
                padding: 4px 10px 0;
                font-size: 10px;
                line-height: 1.4;
                color: var(--wp-text-muted);
            }
            .wp-action-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 26px;
                height: 26px;
                border-radius: 4px;
                text-decoration: none !important;
                color: var(--wp-text-muted) !important;
                background: var(--wp-surface-alt);
                border: 1px solid var(--wp-border);
                transition: all 0.15s ease;
                cursor: pointer;
            }
            .wp-action-btn svg {
                width: 14px;
                height: 14px;
                fill: currentColor;
            }
            .wp-action-btn:hover {
                background: var(--wp-blue);
                border-color: var(--wp-blue);
                color: var(--wp-on-accent) !important;
            }
            .wp-action-btn.delete-btn:hover {
                background: var(--wp-danger);
                border-color: var(--wp-danger);
                color: var(--wp-on-accent) !important;
            }

            #wp-lightbox-modal {
                display: none;
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.88);
                z-index: 10000001;
                align-items: center;
                justify-content: center;
                padding: 24px;
                box-sizing: border-box;
            }
            .wp-lightbox-box {
                position: relative;
                max-width: 92vw;
                max-height: 92vh;
                display: flex;
                flex-direction: column;
                align-items: center;
                background: var(--wp-card-bg);
                border-radius: 6px;
                overflow: hidden;
                box-shadow: 0 8px 32px rgba(0,0,0,0.45);
            }
            .wp-lightbox-toolbar {
                width: 100%;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                padding: 10px 16px;
                background: var(--wp-surface-alt);
                border-bottom: 1px solid var(--wp-border);
                box-sizing: border-box;
            }
            .wp-lightbox-title {
                font-size: 13px;
                font-weight: 600;
                color: var(--wp-text-strong);
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .wp-lightbox-body {
                display: flex;
                align-items: center;
                justify-content: center;
                background: #111;
                padding: 12px;
                max-width: 92vw;
                max-height: calc(92vh - 50px);
                box-sizing: border-box;
            }
            .wp-lightbox-body img {
                display: block;
                max-width: 100%;
                max-height: calc(92vh - 74px);
                object-fit: contain;
            }

            #wp-crop-modal {
                display: none;
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.85);
                z-index: 10000000;
                align-items: center;
                justify-content: center;
            }
            .wp-crop-box {
                background: var(--wp-card-bg);
                width: 900px;
                max-width: 95vw;
                height: 640px;
                max-height: 90vh;
                border-radius: 6px;
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }
            .wp-crop-toolbar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                background: var(--wp-surface-alt);
                padding: 10px 18px;
                border-bottom: 1px solid var(--wp-border);
            }
            .wp-crop-body {
                flex: 1;
                background: #111;
                overflow: hidden;
                position: relative;
                width: 100%;
                height: 480px;
                max-height: 70vh;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .wp-modal-tabs {
                display: flex;
                border-bottom: 1px solid var(--wp-border);
                background: var(--wp-surface-alt);
                padding: 0 15px;
            }
            .wp-modal-tab {
                padding: 12px 18px;
                border: none;
                background: none;
                cursor: pointer;
                font-size: 13px;
                font-weight: 600;
                color: var(--wp-text-muted);
                border-bottom: 3px solid transparent;
            }
            .wp-modal-tab.active {
                color: var(--wp-blue);
                border-bottom-color: var(--wp-blue);
                background: var(--wp-card-bg);
            }
            .wp-modal-dropzone {
                border: 2px dashed var(--wp-blue);
                background: var(--wp-blue-soft);
                padding: 60px 20px;
                text-align: center;
                border-radius: 6px;
                cursor: pointer;
                transition: all 0.2s;
            }
            .wp-modal-dropzone:hover {
                background: var(--wp-blue-soft);
            }
            .wp-modal-item {
                border: 2px solid transparent !important;
                border-radius: 4px !important;
                cursor: pointer !important;
                padding: 6px !important;
                text-align: center !important;
                background: var(--wp-card-bg) !important;
                box-shadow: 0 1px 2px rgba(0,0,0,0.05) !important;
            }
            .wp-modal-item:hover { border-color: var(--wp-blue) !important; }
            .wp-modal-item.selected { border-color: var(--wp-blue) !important; background: var(--wp-blue-soft) !important; }
            .wp-modal-item img { width: 100% !important; height: 80px !important; object-fit: cover !important; border-radius: 3px !important; }

            /* ==============================================================
               BIBLIOTEKA MEDIÓW — WIDOK W STYLU WORDPRESSA
               ============================================================== */
            #wp-media-library {
                width: 100% !important;
                box-sizing: border-box !important;
            }
            .wp-media-library-header {
                display: flex !important;
                align-items: center !important;
                justify-content: space-between !important;
                gap: 16px !important;
                flex-wrap: wrap !important;
                margin: 0 0 16px 0 !important;
            }
            .wp-media-library-header h1 {
                font-size: 23px !important;
                font-weight: 400 !important;
                line-height: 1.3 !important;
                margin: 0 !important;
                padding: 0 !important;
                color: var(--wp-text) !important;
            }
            .wp-media-library-header .button {
                flex-shrink: 0;
            }

            .wp-media-toolbar {
                display: flex !important;
                align-items: center !important;
                justify-content: space-between !important;
                gap: 12px !important;
                flex-wrap: wrap !important;
                background: var(--wp-card-bg) !important;
                border: 1px solid var(--wp-border) !important;
                border-radius: 3px !important;
                box-shadow: none !important;
                padding: 8px 12px !important;
                margin: 0 0 16px 0 !important;
            }
            .wp-media-search-wrap {
                position: relative !important;
                display: flex !important;
                align-items: center !important;
                flex: 1 1 260px !important;
                max-width: 420px !important;
                min-width: 200px !important;
            }
            .wp-media-search-wrap .dashicons {
                position: absolute !important;
                left: 9px !important;
                top: 50% !important;
                transform: translateY(-50%) !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                color: var(--wp-text-faint) !important;
                pointer-events: none !important;
            }
            .wp-media-search-input {
                width: 100% !important;
                height: 32px !important;
                padding: 4px 10px 4px 34px !important;
                border: 1px solid var(--wp-input-border) !important;
                border-radius: 4px !important;
                background: var(--wp-input-bg) !important;
                color: var(--wp-text) !important;
                font-size: 13px !important;
                line-height: 1.4 !important;
                box-sizing: border-box !important;
                -webkit-appearance: none !important;
                appearance: none !important;
            }
            .wp-media-search-input:focus {
                border-color: var(--wp-blue) !important;
                box-shadow: 0 0 0 1px var(--wp-blue) !important;
                outline: 2px solid transparent !important;
            }
            .wp-media-search-input::placeholder {
                color: var(--wp-text-faint) !important;
            }
            .wp-media-toolbar-right {
                display: flex !important;
                align-items: center !important;
                gap: 12px !important;
                flex-wrap: wrap !important;
            }
            .wp-media-filter {
                min-width: 160px !important;
                height: 32px !important;
                min-height: 32px !important;
                padding: 4px 28px 4px 8px !important;
                font-size: 13px !important;
            }
            .wp-media-count {
                color: var(--wp-text-muted) !important;
                font-size: 12px !important;
                white-space: nowrap !important;
            }
            .wp-media-count strong {
                color: var(--wp-text) !important;
            }

            #wp-media-library .wp-media-grid {
                display: grid !important;
                grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)) !important;
                gap: 16px !important;
                margin: 0 0 24px 0 !important;
            }
            #wp-media-library .wp-media-card {
                background: var(--wp-card-bg) !important;
                border: 1px solid var(--wp-border) !important;
                border-radius: 3px !important;
                padding: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                align-items: stretch !important;
                text-align: left !important;
                box-shadow: 0 1px 1px rgba(0,0,0,0.04) !important;
                transition: border-color 0.15s, box-shadow 0.15s !important;
                position: relative !important;
                overflow: hidden !important;
            }
            #wp-media-library .wp-media-card:hover {
                border-color: var(--wp-blue) !important;
                box-shadow: 0 2px 6px rgba(0,0,0,0.1) !important;
            }
            #wp-media-library .wp-media-thumb-link {
                display: block !important;
                width: 100% !important;
                text-decoration: none !important;
                background: var(--wp-surface-alt) !important;
            }
            #wp-media-library .wp-media-thumb {
                width: 100% !important;
                height: 150px !important;
                object-fit: cover !important;
                border-radius: 0 !important;
                background: var(--wp-surface-alt) !important;
                display: block !important;
            }
            #wp-media-library .wp-media-icon {
                width: 100% !important;
                height: 150px !important;
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                background: var(--wp-surface-alt) !important;
                font-weight: 700 !important;
                color: var(--wp-text-muted) !important;
                font-size: 14px !important;
                text-transform: uppercase !important;
                border-radius: 0 !important;
            }
            #wp-media-library .wp-media-title {
                font-size: 12px !important;
                margin: 0 !important;
                padding: 8px 10px !important;
                word-break: break-word !important;
                line-height: 1.35 !important;
                color: var(--wp-text) !important;
                max-height: 42px !important;
                overflow: hidden !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }
            #wp-media-library .wp-media-actions {
                margin: 0 !important;
                padding: 4px !important;
                display: flex !important;
                flex-wrap: wrap !important;
                justify-content: flex-start !important;
                align-items: center !important;
                gap: 2px !important;
                width: 100% !important;
                box-sizing: border-box !important;
                border-top: 1px solid var(--wp-border-light) !important;
            }
            #wp-media-library .wp-media-folder .wp-media-icon svg {
                width: 64px !important;
                height: 64px !important;
            }
            #wp-media-library .wp-action-btn {
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                width: 28px !important;
                height: 28px !important;
                border-radius: 3px !important;
                text-decoration: none !important;
                color: var(--wp-text-muted) !important;
                background: transparent !important;
                border: 1px solid transparent !important;
                cursor: pointer !important;
            }
            #wp-media-library .wp-action-btn svg {
                width: 15px !important;
                height: 15px !important;
                fill: currentColor !important;
            }
            #wp-media-library .wp-action-btn:hover {
                background: var(--wp-surface-alt) !important;
                border-color: var(--wp-border) !important;
                color: var(--wp-blue) !important;
            }
            #wp-media-library .wp-action-btn.delete-btn:hover {
                background: var(--wp-danger) !important;
                border-color: var(--wp-danger) !important;
                color: var(--wp-on-accent) !important;
            }
            .wp-media-empty {
                background: var(--wp-card-bg) !important;
                border: 1px dashed var(--wp-border) !important;
                border-radius: 3px !important;
                padding: 32px 20px !important;
                text-align: center !important;
                color: var(--wp-text-muted) !important;
                font-size: 13px !important;
                margin-bottom: 24px !important;
            }

            @media screen and (max-width: 782px) {
                .wp-media-search-wrap {
                    max-width: none !important;
                    flex-basis: 100% !important;
                }
                .wp-media-toolbar-right {
                    width: 100% !important;
                    justify-content: space-between !important;
                }
                #wp-media-library .wp-media-grid {
                    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)) !important;
                    gap: 12px !important;
                }
            }
        </style>
        <?php
    }
    add_action('header', 'wp_simple_media_universal_styles');
}

# ==============================================================================
# 4. WIDOK UPLOAD.PHP: SIDEBAR, SIATKA Z IKONAMI SVG I CROPPER
# ==============================================================================
if (!function_exists('wp_simple_render_upload_page_script')) {
    function wp_simple_render_upload_page_script() {
        if (function_exists('get_filename_id') && get_filename_id() !== 'upload') { return; }
        $sp_sub_path = '';
        if (isset($_GET['path']) && is_string($_GET['path'])) {
            $sp_sub_path = sp_media_normalize_subdir($_GET['path']);
        }
        $sp_upload_accept = sp_media_upload_accept_attribute();
        $sp_image_ext_json = json_encode(sp_media_library_image_extensions(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $media_labels = [
            'library' => wp_i18n('MEDIA_LIBRARY', 'Media Library'),
            'add' => wp_i18n('MEDIA_ADD', 'Add media'),
            'search' => wp_i18n('MEDIA_SEARCH', 'Search media...'),
            'filter' => wp_i18n('MEDIA_FILTER', 'Filter view'),
            'all' => wp_i18n('MEDIA_ALL', 'All media'),
            'images' => wp_i18n('MEDIA_IMAGES', 'Images'),
            'files' => wp_i18n('MEDIA_FILES', 'Documents and other'),
            'visible' => wp_i18n('MEDIA_VISIBLE', 'Visible:'),
            'empty' => wp_i18n('MEDIA_EMPTY', 'No media found.'),
            'drop' => wp_i18n('MEDIA_DROP', 'Drop files here'),
            'or_click' => wp_i18n('MEDIA_OR_CLICK', 'or click to choose'),
            'crop_title' => wp_i18n('MEDIA_CROP_TITLE', 'Crop:'),
            'rotate_left' => wp_i18n('MEDIA_ROTATE_LEFT', 'Rotate 90° left'),
            'rotate_right' => wp_i18n('MEDIA_ROTATE_RIGHT', 'Rotate 90° right'),
            'flip' => wp_i18n('MEDIA_FLIP', 'Flip horizontally'),
            'flip_short' => wp_i18n('MEDIA_FLIP_SHORT', 'Flip'),
            'aspect' => wp_i18n('MEDIA_ASPECT', 'Aspect ratio'),
            'aspect_any' => wp_i18n('MEDIA_ASPECT_ANY', 'Any'),
            'aspect_square' => wp_i18n('MEDIA_ASPECT_SQUARE', '1:1 (Square)'),
            'aspect_wide' => wp_i18n('MEDIA_ASPECT_WIDE', '16:9 (Wide)'),
            'aspect_standard' => wp_i18n('MEDIA_ASPECT_STANDARD', '4:3 (Standard)'),
            'cancel' => wp_i18n('MEDIA_CANCEL', 'Cancel'),
            'save_new' => wp_i18n('MEDIA_SAVE_NEW', 'Save as new file'),
            'saving_new' => wp_i18n('MEDIA_SAVING_NEW', 'Saving new version...'),
            'crop_error' => wp_i18n('MEDIA_SAVE_CROP_ERROR', 'Could not generate the image crop.'),
            'save_error' => wp_i18n('MEDIA_SAVE_ERROR', 'Error: %s'),
            'save_failed' => wp_i18n('MEDIA_SAVE_FAILED', 'Failed'),
            'network_save_error' => wp_i18n('MEDIA_NETWORK_SAVE_ERROR', 'Network error while saving.'),
            'upload_error' => wp_i18n('MEDIA_UPLOAD_ERROR', 'Error while uploading the file.'),
            'save_file_error' => wp_i18n('MEDIA_SAVE_FILE_ERROR', 'Error saving the file'),
            'enlarge' => wp_i18n('MEDIA_ENLARGE', 'Enlarge / preview full image'),
            'open_file' => wp_i18n('MEDIA_OPEN_FILE', 'Open file'),
            'view' => wp_i18n('MEDIA_VIEW', 'Preview'),
            'crop_edit' => wp_i18n('MEDIA_CROP_EDIT', 'Crop / Edit'),
            'download' => wp_i18n('MEDIA_DOWNLOAD', 'Download'),
            'delete_file' => wp_i18n('MEDIA_DELETE_FILE', 'Delete file'),
            'delete_confirm' => wp_i18n('MEDIA_DELETE_CONFIRM', 'Are you sure you want to delete file %s?'),
            'open_folder' => wp_i18n('MEDIA_OPEN_FOLDER', 'Open folder'),
            'rename_folder' => wp_i18n('MEDIA_RENAME_FOLDER', 'Rename folder'),
            'rename_folder_prompt' => wp_i18n('MEDIA_RENAME_FOLDER_PROMPT', 'New folder name:'),
            'rename_folder_error' => wp_i18n('MEDIA_RENAME_FOLDER_ERROR', 'Could not rename the folder.'),
            'folder_exists' => wp_i18n('MEDIA_FOLDER_EXISTS', 'A folder with this name already exists.'),
            'delete_folder' => wp_i18n('MEDIA_DELETE_FOLDER', 'Delete folder'),
            'delete_folder_confirm' => wp_i18n('MEDIA_DELETE_FOLDER_CONFIRM', 'Are you sure you want to delete folder %s?'),
            'insert_content' => wp_i18n('MEDIA_INSERT_CONTENT', 'Insert into content'),
            'drop_file' => wp_i18n('MEDIA_DROP_FILE', 'Drop file here'),
            'library_tab' => wp_i18n('MEDIA_LIBRARY_TAB', 'Media library'),
            'upload_tab' => wp_i18n('MEDIA_UPLOAD_TAB', 'Upload file'),
            'modal_title' => wp_i18n('MEDIA_MODAL_TITLE', 'Choose or upload media'),
            'insert' => wp_i18n('MEDIA_INSERT', 'Insert'),
            'loading' => wp_i18n('MEDIA_LOADING', 'Loading...'),
            'library_loading' => wp_i18n('MEDIA_LIBRARY_LOADING', 'Loading library...'),
            'list_error' => wp_i18n('MEDIA_LIST_ERROR', 'Could not load the list.'),
            'no_uploads' => wp_i18n('MEDIA_NO_UPLOADS', 'No files in uploads.'),
            'no_files' => wp_i18n('MEDIA_NO_FILES', 'No media found.'),
            'save_success' => wp_i18n('MEDIA_SAVE_SUCCESS', 'Saved successfully.'),
            'some_failed' => wp_i18n('MEDIA_UPLOAD_SOME_FAILED', 'Some files could not be uploaded:'),
            'details' => wp_i18n('MEDIA_DETAILS', 'Media details'),
            'alt' => wp_i18n('MEDIA_ALT', 'Alt text'),
            'title' => wp_i18n('MEDIA_TITLE', 'Title'),
            'description' => wp_i18n('MEDIA_DESCRIPTION', 'Description'),
            'file_name' => wp_i18n('MEDIA_RENAME', 'File name'),
            'rename_hint' => wp_i18n('MEDIA_RENAME_HINT', 'Renaming does not update links already used in content.'),
            'used_in' => wp_i18n('MEDIA_USED_IN', 'Used in'),
            'not_used' => wp_i18n('MEDIA_NOT_USED', 'Not used in any page or component.'),
            'usage_error' => wp_i18n('MEDIA_USAGE_ERROR', 'Could not check where this file is used.'),
            'save' => wp_i18n('MEDIA_SAVE', 'Save'),
            'saved' => wp_i18n('MEDIA_SAVED', 'Details saved.'),
            'meta_error' => wp_i18n('MEDIA_META_ERROR', 'Could not save details.'),
            'rename_error' => wp_i18n('MEDIA_RENAME_ERROR', 'Could not rename the file.'),
            'replace_error' => wp_i18n('MEDIA_REPLACE_ERROR', 'Could not replace the file.'),
            'file_exists' => wp_i18n('MEDIA_FILE_EXISTS', 'A file with this name already exists.'),
            'bulk_selected' => wp_i18n('MEDIA_BULK_SELECTED', '%s selected'),
            'bulk_delete' => wp_i18n('MEDIA_BULK_DELETE', 'Delete selected'),
            'bulk_confirm' => wp_i18n('MEDIA_BULK_DELETE_CONFIRM', 'Delete %s selected files?'),
            'bulk_deleted' => wp_i18n('MEDIA_BULK_DELETED', 'Deleted %s files.'),
            'delete_error' => wp_i18n('MEDIA_DELETE_ERROR', 'Could not delete some files.'),
        ];
        ?>
        <div id="wp-lightbox-modal" role="dialog" aria-modal="true">
            <div class="wp-lightbox-box">
                <div class="wp-lightbox-toolbar">
                    <span class="wp-lightbox-title" id="wp-lightbox-filename"></span>
                    <div style="display:flex; align-items:center; gap:8px; flex-shrink:0;">
                        <a href="#" target="_blank" id="wp-lightbox-open-tab" class="button" style="height:28px; line-height:26px; font-size:12px;"><?php echo sp_e(wp_i18n('MEDIA_OPEN_FILE', 'Open file')); ?></a>
                        <button type="button" id="wp-lightbox-close" style="border:none; background:none; font-size:24px; line-height:1; cursor:pointer; color:var(--wp-text-muted); padding:0 4px;">&times;</button>
                    </div>
                </div>
                <div class="wp-lightbox-body">
                    <img id="wp-lightbox-img" src="" alt="">
                </div>
            </div>
        </div>

        <div id="wp-crop-modal">
            <div class="wp-crop-box">
                <div class="wp-crop-toolbar">
                    <strong style="font-size:14px;"><?php echo sp_e(wp_i18n('MEDIA_CROP_TITLE', 'Crop:')); ?> <span id="wp-crop-filename" style="font-weight:normal; color:var(--wp-text-muted);"></span></strong>
                    <div style="display:flex; gap:6px;">
                        <button type="button" class="button" id="crop-rotate-left" title="<?php echo sp_e(wp_i18n('MEDIA_ROTATE_LEFT', 'Rotate 90° left')); ?>">↺ 90°</button>
                        <button type="button" class="button" id="crop-rotate-right" title="<?php echo sp_e(wp_i18n('MEDIA_ROTATE_RIGHT', 'Rotate 90° right')); ?>">↻ 90°</button>
                        <button type="button" class="button" id="crop-flip-x" title="<?php echo sp_e(wp_i18n('MEDIA_FLIP', 'Flip horizontally')); ?>">↔ <?php echo sp_e(wp_i18n('MEDIA_FLIP_SHORT', 'Flip')); ?></button>
                        <select id="crop-aspect-ratio" class="button" style="height:30px;">
                            <option value="NaN"><?php echo sp_e(wp_i18n('MEDIA_ASPECT', 'Aspect ratio')); ?>: <?php echo sp_e(wp_i18n('MEDIA_ASPECT_ANY', 'Any')); ?></option>
                            <option value="1"><?php echo sp_e(wp_i18n('MEDIA_ASPECT_SQUARE', '1:1 (Square)')); ?></option>
                            <option value="1.77777777778"><?php echo sp_e(wp_i18n('MEDIA_ASPECT_WIDE', '16:9 (Wide)')); ?></option>
                            <option value="1.33333333333"><?php echo sp_e(wp_i18n('MEDIA_ASPECT_STANDARD', '4:3 (Standard)')); ?></option>
                        </select>
                    </div>
                </div>
                <div class="wp-crop-body" id="wp-crop-body-container"></div>
                <div style="padding: 12px 18px; background: var(--wp-card-bg); border-top: 1px solid var(--wp-border); display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="button" id="wp-crop-cancel"><?php echo sp_e(wp_i18n('MEDIA_CANCEL', 'Cancel')); ?></button>
                    <button type="button" class="button button-primary" id="wp-crop-save"><?php echo sp_e(wp_i18n('MEDIA_SAVE_NEW', 'Save as new file')); ?></button>
                </div>
            </div>
        </div>

        <div id="wp-details-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.75); z-index:10000000; align-items:center; justify-content:center;">
            <div style="background:var(--wp-card-bg); width:560px; max-width:95%; max-height:90vh; border-radius:6px; display:flex; flex-direction:column; overflow:hidden;">
                <div style="padding:12px 18px; border-bottom:1px solid var(--wp-border); display:flex; justify-content:space-between; align-items:center; background:var(--wp-surface-alt);">
                    <strong style="font-size:14px;"><?php echo sp_e(wp_i18n('MEDIA_DETAILS', 'Media details')); ?></strong>
                    <button type="button" id="wp-details-close" style="border:none; background:none; font-size:24px; line-height:1; cursor:pointer; color:var(--wp-text-muted);">&times;</button>
                </div>
                <div style="padding:16px 18px; overflow-y:auto; display:flex; flex-direction:column; gap:12px;">
                    <div id="wp-details-file" style="font-size:12px; color:var(--wp-text-muted); word-break:break-all;"></div>
                    <label style="display:block; font-size:12px; font-weight:600;"><?php echo sp_e(wp_i18n('MEDIA_RENAME', 'File name')); ?>
                        <span style="display:flex; align-items:center; gap:4px; margin-top:4px;">
                            <input type="text" id="wp-details-name" class="widefat" style="flex:1;">
                            <span id="wp-details-ext" style="font-size:12px; color:var(--wp-text-muted);"></span>
                        </span>
                    </label>
                    <label style="display:block; font-size:12px; font-weight:600;"><?php echo sp_e(wp_i18n('MEDIA_REPLACE', 'Replace file')); ?>
                        <input type="file" id="wp-details-replace" class="widefat" style="margin-top:4px;">
                    </label>
                    <label style="display:block; font-size:12px; font-weight:600;"><?php echo sp_e(wp_i18n('MEDIA_ALT', 'Alt text')); ?>
                        <input type="text" id="wp-details-alt" class="widefat" style="margin-top:4px;">
                    </label>
                    <label style="display:block; font-size:12px; font-weight:600;"><?php echo sp_e(wp_i18n('MEDIA_TITLE', 'Title')); ?>
                        <input type="text" id="wp-details-title" class="widefat" style="margin-top:4px;">
                    </label>
                    <label style="display:block; font-size:12px; font-weight:600;"><?php echo sp_e(wp_i18n('MEDIA_DESCRIPTION', 'Description')); ?>
                        <textarea id="wp-details-desc" class="widefat" rows="3" style="margin-top:4px;"></textarea>
                    </label>
                    <p style="margin:0; font-size:11px; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('MEDIA_RENAME_HINT', 'Renaming does not update links already used in content.')); ?></p>
                    <div>
                        <strong style="font-size:12px;"><?php echo sp_e(wp_i18n('MEDIA_USED_IN', 'Used in')); ?></strong>
                        <ul id="wp-details-usage" style="margin:6px 0 0; padding-left:18px; font-size:12px;"></ul>
                    </div>
                </div>
                <div style="padding:12px 18px; border-top:1px solid var(--wp-border); background:var(--wp-card-bg); display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" class="button" id="wp-details-cancel"><?php echo sp_e(wp_i18n('MEDIA_CANCEL', 'Cancel')); ?></button>
                    <button type="button" class="button button-primary" id="wp-details-save"><?php echo sp_e(wp_i18n('MEDIA_SAVE', 'Save')); ?></button>
                </div>
            </div>
        </div>

        <script>
        (function() {
            var icons = {
                cloud: '<svg viewBox="0 0 24 24" width="36" height="36"><path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM14 13v4h-4v-4H7l5-5 5 5h-3z"/></svg>',
                folder: '<svg viewBox="0 0 24 24" width="16" height="16"><path d="M10 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/></svg>',
                image: '<svg viewBox="0 0 24 24" width="16" height="16"><path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/></svg>',
                file: '<svg viewBox="0 0 24 24" width="16" height="16"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>',
                view: '<svg viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>',
                crop: '<svg viewBox="0 0 24 24"><path d="M17 15h2V7c0-1.1-.9-2-2-2H9v2h8v8zM7 17V1H5v4H1v2h4v10c0 1.1.9 2 2 2h10v4h2v-4h4v-2H7z"/></svg>',
                download: '<svg viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>',
                trash: '<svg viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>',
                info: '<svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>',
                edit: '<svg viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1.003 1.003 0 0 0 0-1.42l-2.34-2.34a1.003 1.003 0 0 0-1.42 0l-1.83 1.83 3.75 3.75 1.84-1.82z"/></svg>',
                uploadModal: '<svg viewBox="0 0 24 24" width="46" height="46" fill="var(--wp-blue)"><path d="M9 16h6v-6h4l-7-7-7 7h4zm-4 2h14v2H5z"/></svg>'
            };
            var mLabels = <?php echo json_encode($media_labels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var spSubPath = <?php echo json_encode($sp_sub_path, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var spImgExts = <?php echo $sp_image_ext_json; ?>;
            var spMediaNonce = "<?php echo sp_e(sp_nonce('media_upload')); ?>";
            var spUploadsBase = "../data/uploads/" + spSubPath;
            var spThumbsBase = "../data/thumbs/" + spSubPath;

            function escHtml(value) {
                return String(value).replace(/[&<>"']/g, function (ch) {
                    return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch];
                });
            }

            function buildUploadUI() {
                var table = document.getElementById("imageTable");
                var sidebar = document.getElementById("sidebar");
                if (!table || !sidebar) return;
                if (table.dataset.wpBuilt === "true") return;

                table.dataset.wpBuilt = "true";

                var rows = table.querySelectorAll("tr");
                var files = [];
                var folders = [];
                var countImages = 0;
                var countDocs = 0;

                rows.forEach(function(r) {
                    var link = r.querySelector("a.primarylink");
                    if (!link) return;

                    var name = link.textContent.trim();
                    if (!name || (link.getAttribute("href") && link.getAttribute("href").indexOf("deletefile") !== -1)) return;

                    var ext = name.split(".").pop().toLowerCase();
                    var isImg = spImgExts.indexOf(ext) !== -1;
                    
                    if (isImg) countImages++; else countDocs++;

                    var directFileUrl = spUploadsBase + encodeURIComponent(name);
                    // Cache-busting dla miniatury
                    var thumbSrc = isImg ? (spThumbsBase + "thumbnail." + encodeURIComponent(name) + "?v=" + Date.now()) : directFileUrl;

                    var delLink = r.querySelector("a.delconfirm, a.delete, a[href*='deletefile']");
                    var delHref = delLink ? delLink.getAttribute("href") : "";

                    files.push({ 
                        name: name, 
                        rel: spSubPath + name,
                        url: directFileUrl, 
                        thumb: thumbSrc, 
                        ext: ext, 
                        isImg: isImg, 
                        delHref: delHref 
                    });
                });

                table.querySelectorAll("tr.folder").forEach(function(r) {
                    var link = r.querySelector("td a[href*='upload.php']");
                    if (!link) return;

                    var nameNode = link.querySelector("strong");
                    var name = (nameNode ? nameNode.textContent : link.textContent).trim();
                    if (!name || name.toLowerCase() === "simplepress") return;

                    var delLink = r.querySelector("a.delconfirm, a[href*='deletefile']");
                    var itemsNode = r.querySelector("td span");

                    folders.push({
                        name: name,
                        href: link.getAttribute("href") || "",
                        delHref: delLink ? delLink.getAttribute("href") : "",
                        items: itemsNode ? itemsNode.textContent.trim() : ""
                    });
                });

                var totalItems = files.length + folders.length;

                // Panel boczny (zachowaj istniejące podmenu .snav)
                var preservedSnav = sidebar.querySelector("ul.snav");
                sidebar.innerHTML = `
                    <div class="wp-sidebar-card">
                        <h4 style="margin:0 0 10px 0; font-size:14px; font-weight:600; color:var(--wp-text-strong);">${mLabels.add}</h4>
                        <div class="wp-sidebar-dropzone" id="wp-side-dropzone">
                            <input type="file" id="wp-side-file-input" multiple accept="<?php echo sp_e($sp_upload_accept); ?>" style="display:none;">
                            <div class="icon-wrap">${icons.cloud}</div>
                            <p>${mLabels.drop}</p>
                            <span>${mLabels.or_click}</span>
                            <div class="wp-side-progress-wrap" id="wp-side-pwrap">
                                <div class="wp-side-progress-bar" id="wp-side-pbar"></div>
                            </div>
                        </div>
                    </div>

                    <div class="wp-sidebar-card">
                        <h4 style="margin:0 0 8px 0; font-size:13px; font-weight:600; color:var(--wp-text-strong); text-transform:uppercase; letter-spacing:0.5px;">${mLabels.filter}</h4>
                        <div class="wp-filter-group">
                            <a class="wp-side-filter-btn active" data-type="all">
                                <span class="btn-inner">${icons.folder} ${mLabels.all}</span>
                                <span class="count-badge">${totalItems}</span>
                            </a>
                            <a class="wp-side-filter-btn" data-type="image">
                                <span class="btn-inner">${icons.image} ${mLabels.images}</span>
                                <span class="count-badge">${countImages}</span>
                            </a>
                            <a class="wp-side-filter-btn" data-type="file">
                                <span class="btn-inner">${icons.file} ${mLabels.files}</span>
                                <span class="count-badge">${countDocs}</span>
                            </a>
                        </div>
                    </div>
                `;
                if (preservedSnav) {
                    sidebar.insertBefore(preservedSnav, sidebar.firstChild);
                }

                var dropzone = document.getElementById("wp-side-dropzone");
                var fileInput = document.getElementById("wp-side-file-input");

                dropzone.addEventListener("click", function() { fileInput.click(); });
                dropzone.addEventListener("dragover", function(e) { e.preventDefault(); dropzone.classList.add("dragover"); });
                dropzone.addEventListener("dragleave", function() { dropzone.classList.remove("dragover"); });
                dropzone.addEventListener("drop", function(e) {
                    e.preventDefault();
                    dropzone.classList.remove("dragover");
                    if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                        uploadSidebarFiles(e.dataTransfer.files);
                    }
                });

                fileInput.addEventListener("change", function() {
                    if (this.files && this.files.length > 0) uploadSidebarFiles(this.files);
                });

                function uploadSidebarFiles(filesToUp) {
                    var pWrap = document.getElementById("wp-side-pwrap");
                    var pBar = document.getElementById("wp-side-pbar");
                    pWrap.style.display = "block";
                    pBar.style.width = "0%";

                    var formData = new FormData();
                    for (var i = 0; i < filesToUp.length; i++) {
                        formData.append("file[]", filesToUp[i]);
                    }
                    formData.append("sp_nonce", "<?php echo sp_e(sp_nonce('media_upload')); ?>");
                    formData.append("path", spSubPath);

                    var xhr = new XMLHttpRequest();
                    xhr.open("POST", "upload.php?action=wp_simple_async_upload");

                    xhr.upload.onprogress = function(e) {
                        if (e.lengthComputable) {
                            pBar.style.width = ((e.loaded / e.total) * 100) + "%";
                        }
                    };

                    xhr.onload = function() {
                        var res = null;
                        try { res = JSON.parse(xhr.responseText); } catch (err) {}
                        if (xhr.status >= 200 && xhr.status < 300 && res && res.status === "success") {
                            pBar.style.width = "100%";
                            if (res.errors && res.errors.length) {
                                alert(mLabels.some_failed + "\n" + res.errors.map(function (item) {
                                    return (item.name ? item.name + ": " : "") + item.message;
                                }).join("\n"));
                            }
                            setTimeout(function() { window.location.reload(); }, 300);
                        } else {
                            pBar.style.width = "0%";
                            pWrap.style.display = "none";
                            alert(res && res.message ? res.message : mLabels.upload_error);
                        }
                    };

                    xhr.onerror = function() {
                        alert(mLabels.upload_error);
                        pWrap.style.display = "none";
                    };

                    xhr.send(formData);
                }

                // Nagłówek, toolbar i siatka w stylu WordPressa
                var library = document.createElement("div");
                library.id = "wp-media-library";
                library.innerHTML = `
                    <div class="wp-media-library-header">
                        <h3>${mLabels.library}</h3>
                        <button type="button" class="button button-primary" id="wp-media-add-btn">${mLabels.add}</button>
                    </div>
                    <div class="wp-media-toolbar">
                        <div class="wp-media-search-wrap">
                            <span class="dashicons dashicons-search" aria-hidden="true"></span>
                            <input type="search" id="wp-media-search" class="wp-media-search-input" placeholder="${mLabels.search}" aria-label="${mLabels.search}">
                        </div>
                        <div class="wp-media-toolbar-right">
                            <select id="wp-media-filter" class="wp-media-filter" aria-label="${mLabels.filter}">
                                <option value="all">${mLabels.all}</option>
                                <option value="image">${mLabels.images}</option>
                                <option value="file">${mLabels.files}</option>
                            </select>
                            <span class="wp-media-count">${mLabels.visible} <strong id="wp-filter-count">${totalItems}</strong></span>
                        </div>
                    </div>
                    <div class="wp-bulk-bar" id="wp-bulk-bar" style="display:none;">
                        <span id="wp-bulk-count"></span>
                        <button type="button" class="button" id="wp-bulk-delete">${mLabels.bulk_delete}</button>
                    </div>
                    <div class="wp-media-empty" id="wp-media-empty" style="display:none">${mLabels.empty}</div>
                `;

                var grid = document.createElement("div");
                grid.className = "wp-media-grid";

                folders.forEach(function(f) {
                    var card = document.createElement("div");
                    card.className = "wp-media-card wp-media-folder";
                    card.dataset.name = String(f.name).toLowerCase();
                    card.dataset.rel = spSubPath + f.name;
                    card.dataset.type = "folder";

                    var folderHref = escHtml(f.href);
                    var folderName = escHtml(f.name);
                    var folderRel = escHtml(spSubPath + f.name);
                    var itemsHtml = f.items ? `<span class="wp-folder-items">${escHtml(f.items)}</span>` : '';
                    var deleteMsg = mLabels.delete_folder_confirm.replace('%s', f.name).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                    var renameBtn = `<a href="#" class="wp-action-btn wp-rename-folder-btn" data-rel="${folderRel}" data-name="${folderName}" title="${mLabels.rename_folder}">${icons.edit}</a>`;
                    var delBtn = f.delHref ? `<a href="${escHtml(f.delHref)}" class="wp-action-btn delete-btn" title="${mLabels.delete_folder}" onclick="return confirm('${deleteMsg}');">${icons.trash}</a>` : '';

                    card.innerHTML = `
                        <a href="${folderHref}" class="wp-media-thumb-link wp-folder-link" title="${mLabels.open_folder}">
                            <div class="wp-media-icon">${icons.folder}</div>
                            ${itemsHtml}
                        </a>
                        <div class="wp-media-title" title="${folderName}"><a href="${folderHref}">${folderName}</a></div>
                        <div class="wp-media-actions">
                            ${renameBtn}
                            <a href="${folderHref}" class="wp-action-btn" title="${mLabels.open_folder}">${icons.view}</a>
                            ${delBtn}
                        </div>
                    `;
                    grid.appendChild(card);
                });

                files.forEach(function(f) {
                    var card = document.createElement("div");
                    card.className = "wp-media-card";
                    card.dataset.name = String(f.name).toLowerCase();
                    card.dataset.rel = f.rel;
                    card.dataset.type = f.isImg ? "image" : "file";

                    var previewHtml = f.isImg
                        ? `<a href="${f.url}" class="wp-media-thumb-link wp-lightbox-trigger" data-url="${f.url}" data-name="${escHtml(f.name)}" title="${mLabels.enlarge}">
                             <img src="${f.thumb}" class="wp-media-thumb" loading="lazy" alt="${escHtml(f.name)}" onerror="this.src='${f.url}'">
                           </a>`
                        : `<a href="${f.url}" target="_blank" class="wp-media-thumb-link" title="${mLabels.open_file}">
                             <div class="wp-media-icon">${escHtml(f.ext)}</div>
                           </a>`;

                    var viewBtn = f.isImg
                        ? `<a href="${f.url}" class="wp-action-btn wp-lightbox-trigger" data-url="${f.url}" data-name="${escHtml(f.name)}" title="${mLabels.view}">${icons.view}</a>`
                        : `<a href="${f.url}" target="_blank" class="wp-action-btn" title="${mLabels.view}">${icons.view}</a>`;
                    var editBtn = (f.isImg && f.ext !== "svg") ? `<a class="wp-action-btn wp-crop-btn" data-url="${f.url}" data-name="${escHtml(f.name)}" title="${mLabels.crop_edit}">${icons.crop}</a>` : '';
                    var detailsBtn = `<a class="wp-action-btn wp-details-btn" data-rel="${escHtml(f.rel)}" data-name="${escHtml(f.name)}" title="${mLabels.details}">${icons.info}</a>`;
                    var dlBtn = `<a href="${f.url}" download="${escHtml(f.name)}" class="wp-action-btn" title="${mLabels.download}">${icons.download}</a>`;
                    var deleteMsg = mLabels.delete_confirm.replace('%s', f.name).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                    var delBtn = f.delHref ? `<a href="${f.delHref}" class="wp-action-btn delete-btn" title="${mLabels.delete_file}" onclick="return confirm('${deleteMsg}');">${icons.trash}</a>` : '';

                    card.innerHTML = `
                        ${previewHtml}
                        <div class="wp-media-title" title="${escHtml(f.name)}">${escHtml(f.name)}</div>
                        <div class="wp-media-actions">
                            ${detailsBtn}
                            ${viewBtn}
                            ${editBtn}
                            ${dlBtn}
                            ${delBtn}
                        </div>
                    `;

                    var checkLabel = document.createElement("label");
                    checkLabel.className = "wp-media-check";
                    checkLabel.innerHTML = `<input type="checkbox" class="wp-media-select" value="${escHtml(f.rel)}">`;
                    card.appendChild(checkLabel);

                    grid.appendChild(card);
                });

                library.appendChild(grid);
                var nativeCrumbs = document.querySelector(".h5.clearfix");
                if (nativeCrumbs) {
                    library.insertBefore(nativeCrumbs, grid);
                }
                var libraryHost = document.querySelector("#maincontent .main") || document.querySelector("#maincontent");
                if (libraryHost) {
                    libraryHost.insertBefore(library, libraryHost.firstChild);
                }
                document.body.classList.add("wp-media-ready");

                var addMediaBtn = document.getElementById("wp-media-add-btn");
                if (addMediaBtn && fileInput) {
                    addMediaBtn.addEventListener("click", function() { fileInput.click(); });
                }

                // Bulk selection + delete
                var bulkBar = document.getElementById("wp-bulk-bar");
                var bulkCount = document.getElementById("wp-bulk-count");
                var bulkDelete = document.getElementById("wp-bulk-delete");

                function selectedRels() {
                    return Array.prototype.map.call(
                        grid.querySelectorAll(".wp-media-select:checked"),
                        function (input) { return input.value; }
                    );
                }

                function updateBulk() {
                    var rels = selectedRels();
                    if (bulkBar) bulkBar.style.display = rels.length ? "flex" : "none";
                    if (bulkCount) bulkCount.textContent = mLabels.bulk_selected.replace("%s", String(rels.length));
                }

                grid.addEventListener("change", function (event) {
                    if (event.target && event.target.classList.contains("wp-media-select")) updateBulk();
                });

                if (bulkDelete) {
                    bulkDelete.addEventListener("click", function () {
                        var rels = selectedRels();
                        if (!rels.length) return;
                        if (!window.confirm(mLabels.bulk_confirm.replace("%s", String(rels.length)))) return;
                        var form = new FormData();
                        form.append("sp_nonce", spMediaNonce);
                        form.append("paths", JSON.stringify(rels));
                        bulkDelete.disabled = true;
                        fetch("upload.php?action=wp_simple_media_delete", { method: "POST", body: form, credentials: "same-origin" })
                            .then(function (response) { return response.json(); })
                            .then(function (res) {
                                bulkDelete.disabled = false;
                                if (res && (res.status === "success" || res.status === "partial")) {
                                    if (res.errors && res.errors.length) {
                                        alert(mLabels.delete_error + "\n" + res.errors.join("\n"));
                                    }
                                    window.location.reload();
                                } else {
                                    alert((res && res.message) || mLabels.delete_error);
                                }
                            })
                            .catch(function () {
                                bulkDelete.disabled = false;
                                alert(mLabels.delete_error);
                            });
                    });
                }

                // Media details (alt/title/description + rename + usage)
                var detailsModal = document.getElementById("wp-details-modal");
                var detailsFile = document.getElementById("wp-details-file");
                var detailsName = document.getElementById("wp-details-name");
                var detailsExt = document.getElementById("wp-details-ext");
                var detailsReplace = document.getElementById("wp-details-replace");
                var detailsAlt = document.getElementById("wp-details-alt");
                var detailsTitle = document.getElementById("wp-details-title");
                var detailsDesc = document.getElementById("wp-details-desc");
                var detailsUsage = document.getElementById("wp-details-usage");
                var detailsSave = document.getElementById("wp-details-save");

                function closeDetails() {
                    if (detailsModal) detailsModal.style.display = "none";
                }

                function renderUsage(usage) {
                    detailsUsage.innerHTML = "";
                    if (!usage || !usage.length) {
                        var none = document.createElement("li");
                        none.textContent = mLabels.not_used;
                        detailsUsage.appendChild(none);
                        return;
                    }
                    usage.forEach(function (item) {
                        var li = document.createElement("li");
                        var title = item.title || item.url || "";
                        li.textContent = title + (item.url ? " — " + item.url : "");
                        detailsUsage.appendChild(li);
                    });
                }

                function openDetails(rel, name) {
                    if (!detailsModal) return;
                    detailsModal.dataset.rel = rel;
                    detailsModal.dataset.name = name;
                    detailsFile.textContent = rel;
                    detailsName.value = name.replace(/\.[^.]+$/, "");
                    detailsExt.textContent = "." + (name.split(".").pop() || "");
                    if (detailsReplace) {
                        detailsReplace.value = "";
                        detailsReplace.accept = "." + (name.split(".").pop() || "");
                    }
                    detailsAlt.value = "";
                    detailsAlt.placeholder = name;
                    detailsTitle.value = "";
                    detailsDesc.value = "";
                    detailsUsage.innerHTML = "";
                    var loading = document.createElement("li");
                    loading.textContent = mLabels.library_loading;
                    detailsUsage.appendChild(loading);
                    detailsModal.style.display = "flex";

                    fetch("upload.php?action=wp_simple_media_usage&path=" + encodeURIComponent(rel), { credentials: "same-origin" })
                        .then(function (response) { return response.json(); })
                        .then(function (res) {
                            if (!res || res.status !== "success") throw new Error((res && res.message) || mLabels.usage_error);
                            detailsAlt.value = res.meta && res.meta.alt ? res.meta.alt : "";
                            detailsTitle.value = res.meta && res.meta.title ? res.meta.title : "";
                            detailsDesc.value = res.meta && res.meta.description ? res.meta.description : "";
                            renderUsage(res.usage);
                        })
                        .catch(function () {
                            detailsUsage.innerHTML = "";
                            var error = document.createElement("li");
                            error.textContent = mLabels.usage_error;
                            detailsUsage.appendChild(error);
                        });
                }

                grid.addEventListener("click", function (event) {
                    var folderBtn = event.target.closest ? event.target.closest(".wp-rename-folder-btn") : null;
                    if (folderBtn) {
                        event.preventDefault();
                        var oldRel = folderBtn.getAttribute("data-rel") || "";
                        var oldName = folderBtn.getAttribute("data-name") || "";
                        var nextName = window.prompt(mLabels.rename_folder_prompt, oldName);
                        if (nextName === null) return;
                        nextName = nextName.trim();
                        if (!nextName || nextName === oldName) return;
                        var form = new FormData();
                        form.append("sp_nonce", spMediaNonce);
                        form.append("path", oldRel);
                        form.append("name", nextName);
                        fetch("upload.php?action=wp_simple_media_rename_folder", { method: "POST", body: form, credentials: "same-origin" })
                            .then(function (response) { return response.json(); })
                            .then(function (res) {
                                if (res && res.status === "success") {
                                    window.location.reload();
                                } else {
                                    alert((res && res.message) || mLabels.rename_folder_error);
                                }
                            })
                            .catch(function () {
                                alert(mLabels.rename_folder_error);
                            });
                        return;
                    }
                    var btn = event.target.closest ? event.target.closest(".wp-details-btn") : null;
                    if (!btn) return;
                    event.preventDefault();
                    openDetails(btn.getAttribute("data-rel"), btn.getAttribute("data-name"));
                });

                if (detailsModal) {
                    var detailsClose = document.getElementById("wp-details-close");
                    var detailsCancel = document.getElementById("wp-details-cancel");
                    if (detailsClose) detailsClose.addEventListener("click", closeDetails);
                    if (detailsCancel) detailsCancel.addEventListener("click", closeDetails);
                    if (detailsReplace) {
                        detailsReplace.addEventListener("change", function () {
                            var file = this.files && this.files[0];
                            var rel = detailsModal.dataset.rel;
                            if (!file || !rel) return;
                            var form = new FormData();
                            form.append("sp_nonce", spMediaNonce);
                            form.append("path", rel);
                            form.append("file", file);
                            detailsSave.disabled = true;
                            fetch("upload.php?action=wp_simple_media_replace", { method: "POST", body: form, credentials: "same-origin" })
                                .then(function (response) { return response.json(); })
                                .then(function (res) {
                                    detailsSave.disabled = false;
                                    detailsReplace.value = "";
                                    if (res && res.status === "success") {
                                        window.location.reload();
                                    } else {
                                        alert((res && res.message) || mLabels.replace_error);
                                    }
                                })
                                .catch(function () {
                                    detailsSave.disabled = false;
                                    detailsReplace.value = "";
                                    alert(mLabels.replace_error);
                                });
                        });
                    }
                    detailsModal.addEventListener("click", function (event) {
                        if (event.target === detailsModal) closeDetails();
                    });
                }

                if (detailsSave) {
                    detailsSave.addEventListener("click", function () {
                        var rel = detailsModal.dataset.rel;
                        var currentName = detailsModal.dataset.name;
                        if (!rel) return;

                        var saveMeta = function (targetRel) {
                            var form = new FormData();
                            form.append("sp_nonce", spMediaNonce);
                            form.append("path", targetRel);
                            form.append("alt", detailsAlt.value);
                            form.append("title", detailsTitle.value);
                            form.append("description", detailsDesc.value);
                            detailsSave.disabled = true;
                            fetch("upload.php?action=wp_simple_media_meta", { method: "POST", body: form, credentials: "same-origin" })
                                .then(function (response) { return response.json(); })
                                .then(function (res) {
                                    detailsSave.disabled = false;
                                    if (res && res.status === "success") {
                                        window.location.reload();
                                    } else {
                                        alert((res && res.message) || mLabels.meta_error);
                                    }
                                })
                                .catch(function () {
                                    detailsSave.disabled = false;
                                    alert(mLabels.meta_error);
                                });
                        };

                        var newBase = detailsName.value.trim();
                        var oldBase = currentName.replace(/\.[^.]+$/, "");
                        if (newBase && newBase !== oldBase) {
                            var form = new FormData();
                            form.append("sp_nonce", spMediaNonce);
                            form.append("path", rel);
                            form.append("name", newBase);
                            detailsSave.disabled = true;
                            fetch("upload.php?action=wp_simple_media_rename", { method: "POST", body: form, credentials: "same-origin" })
                                .then(function (response) { return response.json(); })
                                .then(function (res) {
                                    detailsSave.disabled = false;
                                    if (res && res.status === "success" && res.file) {
                                        saveMeta(res.file.display);
                                    } else {
                                        alert((res && res.message) || mLabels.rename_error);
                                    }
                                })
                                .catch(function () {
                                    detailsSave.disabled = false;
                                    alert(mLabels.rename_error);
                                });
                        } else {
                            saveMeta(rel);
                        }
                    });
                }

                var activeFilterType = "all";

                function filterMedia() {
                    var search = document.getElementById("wp-media-search");
                    var empty = document.getElementById("wp-media-empty");
                    var q = search ? search.value.toLowerCase().trim() : "";
                    var visibleCount = 0;

                    grid.querySelectorAll(".wp-media-card").forEach(function(card) {
                        var matchesName = !q || card.dataset.name.indexOf(q) !== -1;
                        var isFolder = card.dataset.type === "folder";
                        var matchesType = isFolder || (activeFilterType === "all") || (card.dataset.type === activeFilterType);

                        if (matchesName && matchesType) {
                            card.classList.remove("wp-hidden");
                            visibleCount++;
                        } else {
                            card.classList.add("wp-hidden");
                        }
                    });

                    var count = document.getElementById("wp-filter-count");
                    if (count) count.textContent = visibleCount;
                    if (empty) empty.style.display = visibleCount === 0 ? "block" : "none";
                }

                function setFilter(type) {
                    activeFilterType = type;
                    document.querySelectorAll(".wp-side-filter-btn").forEach(function(b) {
                        b.classList.toggle("active", b.dataset.type === type);
                    });
                    var filterSelect = document.getElementById("wp-media-filter");
                    if (filterSelect) filterSelect.value = type;
                    filterMedia();
                }

                var searchInput = document.getElementById("wp-media-search");
                if (searchInput) searchInput.addEventListener("input", filterMedia);
                var filterSelect = document.getElementById("wp-media-filter");
                if (filterSelect) filterSelect.addEventListener("change", function() { setFilter(this.value); });

                document.querySelectorAll(".wp-side-filter-btn").forEach(function(btn) {
                    btn.addEventListener("click", function(e) {
                        e.preventDefault();
                        setFilter(this.dataset.type || "all");
                    });
                });

                filterMedia();

                // Obsługa Lightboxa podglądu zdjęć
                var lightboxModal = document.getElementById("wp-lightbox-modal");
                var lightboxImg = document.getElementById("wp-lightbox-img");
                var lightboxFilename = document.getElementById("wp-lightbox-filename");
                var lightboxOpenTab = document.getElementById("wp-lightbox-open-tab");
                var lightboxClose = document.getElementById("wp-lightbox-close");

                function openLightbox(url, name) {
                    if (!lightboxModal || !lightboxImg) return;
                    lightboxImg.src = url + "?t=" + Date.now();
                    lightboxImg.alt = name || "";
                    if (lightboxFilename) lightboxFilename.textContent = name || "";
                    if (lightboxOpenTab) lightboxOpenTab.href = url;
                    lightboxModal.style.display = "flex";
                }

                function closeLightbox() {
                    if (!lightboxModal) return;
                    lightboxModal.style.display = "none";
                    if (lightboxImg) lightboxImg.src = "";
                }

                document.querySelectorAll(".wp-lightbox-trigger").forEach(function(el) {
                    el.addEventListener("click", function(e) {
                        e.preventDefault();
                        openLightbox(this.dataset.url, this.dataset.name);
                    });
                });

                if (lightboxClose) {
                    lightboxClose.addEventListener("click", closeLightbox);
                }
                if (lightboxModal) {
                    lightboxModal.addEventListener("click", function(e) {
                        if (e.target === lightboxModal) closeLightbox();
                    });
                }
                document.addEventListener("keydown", function(e) {
                    if (e.key === "Escape" && lightboxModal && lightboxModal.style.display === "flex") {
                        closeLightbox();
                    }
                });

                // Obsługa Cropper.js
                var cropper = null;
                var currentEditingFile = "";
                var cropModal = document.getElementById("wp-crop-modal");
                var cropContainer = document.getElementById("wp-crop-body-container");

                document.querySelectorAll(".wp-crop-btn").forEach(function(btn) {
                    btn.addEventListener("click", function() {
                        currentEditingFile = this.dataset.name;
                        document.getElementById("wp-crop-filename").textContent = currentEditingFile;
                        
                        var targetUrl = spUploadsBase + encodeURIComponent(currentEditingFile);

                        if (cropper) {
                            cropper.destroy();
                            cropper = null;
                        }

                        cropContainer.innerHTML = '';
                        var newImg = document.createElement("img");
                        newImg.style.display = "block";
                        newImg.style.maxWidth = "100%";
                        newImg.style.maxHeight = "460px";
                        cropContainer.appendChild(newImg);

                        cropModal.style.display = "flex";

                        newImg.onload = function() {
                            cropper = new Cropper(newImg, {
                                viewMode: 1,
                                dragMode: 'crop',
                                autoCropArea: 0.85,
                                restore: false,
                                guides: true,
                                center: true,
                                highlight: false,
                                cropBoxMovable: true,
                                cropBoxResizable: true,
                                toggleDragModeOnDblclick: false,
                                responsive: true
                            });
                        };

                        newImg.src = targetUrl + "?t=" + Date.now();
                    });
                });

                document.getElementById("wp-crop-cancel").addEventListener("click", function() {
                    cropModal.style.display = "none";
                    if (cropper) { cropper.destroy(); cropper = null; }
                    cropContainer.innerHTML = '';
                });

                document.getElementById("crop-rotate-left").addEventListener("click", function() { if (cropper) cropper.rotate(-90); });
                document.getElementById("crop-rotate-right").addEventListener("click", function() { if (cropper) cropper.rotate(90); });

                var flipX = false;
                document.getElementById("crop-flip-x").addEventListener("click", function() {
                    if (cropper) { flipX = !flipX; cropper.scaleX(flipX ? -1 : 1); }
                });

                document.getElementById("crop-aspect-ratio").addEventListener("change", function() {
                    if (cropper) cropper.setAspectRatio(parseFloat(this.value));
                });

                document.getElementById("wp-crop-save").addEventListener("click", function() {
                    if (!cropper) return;
                    var saveBtn = this;
                    saveBtn.disabled = true;
                    saveBtn.textContent = mLabels.saving_new;

                    try {
                        var canvas = cropper.getCroppedCanvas();
                        if (!canvas) {
                            alert(mLabels.crop_error);
                            saveBtn.disabled = false;
                            saveBtn.textContent = mLabels.save_new;
                            return;
                        }
                        var base64Data = canvas.toDataURL("image/jpeg", 0.93);

                        fetch("upload.php?action=wp_simple_save_crop", {
                            method: "POST",
                            headers: { "Content-Type": "application/json", "X-SimplePress-Nonce": "<?php echo sp_e(sp_nonce('media_crop')); ?>" },
                            body: JSON.stringify({ filename: currentEditingFile, path: spSubPath, image: base64Data })
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status === "success") { 
                                window.location.reload(); 
                            } else { 
                                alert(mLabels.save_error.replace('%s', res.message || mLabels.save_failed)); 
                                saveBtn.disabled = false; 
                                saveBtn.textContent = mLabels.save_new; 
                            }
                        })
                        .catch(() => { 
                            alert(mLabels.network_save_error); 
                            saveBtn.disabled = false; 
                            saveBtn.textContent = mLabels.save_new; 
                        });
                    } catch(err) {
                        alert(mLabels.save_error.replace('%s', err.message));
                        saveBtn.disabled = false;
                        saveBtn.textContent = mLabels.save_new;
                    }
                });
            }

            buildUploadUI();
            document.addEventListener("DOMContentLoaded", buildUploadUI);
            window.addEventListener("load", buildUploadUI);
            setTimeout(buildUploadUI, 200);
            setTimeout(buildUploadUI, 600);

            // The native GetSimple AJAX handler reloads the old table, which is
            // hidden in the SimplePress UI. Submit the "new folder" form with a
            // normal navigation so the media library is rebuilt.
            document.addEventListener("submit", function (e) {
                var form = e.target;
                if (!form || !form.closest || !form.closest("#new-folder")) return;
                if (!document.body.classList.contains("wp-media-ready")) return;
                e.preventDefault();
                e.stopPropagation();
                var params = new URLSearchParams();
                new FormData(form).forEach(function (value, key) { params.append(key, value); });
                var action = form.getAttribute("action") || "upload.php";
                window.location.href = action + (action.indexOf("?") === -1 ? "?" : "&") + params.toString();
            }, true);
        })();
        </script>
        <?php
    }
    add_action('footer', 'wp_simple_render_upload_page_script');
}

# ==============================================================================
# 5. MODAL W EDIT.PHP
# ==============================================================================
if (!function_exists('wp_simple_render_edit_media_modal')) {
    function wp_simple_render_edit_media_modal() {
        $sp_upload_accept = sp_media_upload_accept_attribute();
        ?>
        <div id="wp-media-btn-container" style="margin: 12px 0; clear: both;">
            <button type="button" id="wp-btn-open-media" class="button" style="display:inline-flex; align-items:center; gap:6px; font-weight:600; cursor:pointer;">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/></svg>
                <?php echo sp_e(wp_i18n('MEDIA_ADD_MEDIA', 'Add media')); ?>
            </button>
        </div>

        <div id="wp-media-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.75); z-index:9999999; align-items:center; justify-content:center;">
            <div style="background: var(--wp-card-bg); width:880px; max-width:95%; height:620px; max-height:90vh; border-radius:6px; box-shadow:0 5px 25px rgba(0,0,0,0.3); display:flex; flex-direction:column; overflow:hidden;">
                
                <div style="padding:14px 20px; border-bottom: 1px solid var(--wp-border); display:flex; justify-content:space-between; align-items:center; background:var(--wp-surface-alt);">
                    <h3 style="margin:0 !important; font-size:16px; font-weight:600; color:var(--wp-text-strong);"><?php echo sp_e(wp_i18n('MEDIA_MODAL_TITLE', 'Choose or upload media')); ?></h3>
                    <button type="button" id="wp-media-close" style="border:none; background:none; font-size:24px; line-height:1; cursor:pointer; color:var(--wp-text-muted);">&times;</button>
                </div>

                <div class="wp-modal-tabs">
                    <button type="button" class="wp-modal-tab active" id="tab-btn-library"><?php echo sp_e(wp_i18n('MEDIA_LIBRARY_TAB', 'Media library')); ?></button>
                    <button type="button" class="wp-modal-tab" id="tab-btn-upload"><?php echo sp_e(wp_i18n('MEDIA_UPLOAD_TAB', 'Upload file')); ?></button>
                </div>

                <div id="wp-tab-content-library" style="flex:1; overflow-y:auto; padding:18px 20px; background:var(--wp-content-bg);">
                    <div id="wp-modal-list" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(115px, 1fr)); gap:12px;">
                        <?php echo sp_e(wp_i18n('MEDIA_LOADING', 'Loading...')); ?>
                    </div>
                </div>

                <div id="wp-tab-content-upload" style="flex:1; overflow-y:auto; padding:30px; background: var(--wp-card-bg); display:none; flex-direction:column; align-items:center; justify-content:center;">
                    <div class="wp-modal-dropzone" id="wp-modal-dropzone" style="width:100%; max-width:480px;">
                        <input type="file" id="wp-modal-file-input" accept="<?php echo sp_e($sp_upload_accept); ?>" style="display:none;">
                        <div style="display:flex; justify-content:center; margin-bottom:10px;">
                            <svg viewBox="0 0 24 24" width="46" height="46" fill="var(--wp-blue)"><path d="M9 16h6v-6h4l-7-7-7 7h4zm-4 2h14v2H5z"/></svg>
                        </div>
                        <h4 style="margin:0 0 6px 0; font-size:15px; color:var(--wp-text-strong);"><?php echo sp_e(wp_i18n('MEDIA_DROP_FILE', 'Drop file here')); ?></h4>
                        <p style="margin:0; font-size:12px; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('MEDIA_OR_CLICK', 'or click to choose')); ?></p>
                        <div class="wp-side-progress-wrap" id="wp-modal-pwrap" style="max-width:280px; margin:15px auto 0;">
                            <div class="wp-side-progress-bar" id="wp-modal-pbar"></div>
                        </div>
                    </div>
                </div>

                <div style="padding:12px 20px; border-top: 1px solid var(--wp-border); background: var(--wp-card-bg); display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" id="wp-media-cancel" class="button" style="padding:6px 14px; cursor:pointer;"><?php echo sp_e(wp_i18n('MEDIA_CANCEL', 'Cancel')); ?></button>
                    <button type="button" id="wp-media-insert" class="button button-primary" style="padding:6px 14px; cursor:pointer;" disabled><?php echo sp_e(wp_i18n('MEDIA_INSERT_CONTENT', 'Insert into content')); ?></button>
                </div>
            </div>
        </div>

        <?php
        $modal_labels = [
            'library_loading' => wp_i18n('MEDIA_LIBRARY_LOADING', 'Loading library...'),
            'list_error' => wp_i18n('MEDIA_LIST_ERROR', 'Could not load the list.'),
            'no_uploads' => wp_i18n('MEDIA_NO_UPLOADS', 'No files in uploads.'),
            'save_error' => wp_i18n('MEDIA_SAVE_ERROR', 'Error: %s'),
            'save_file_error' => wp_i18n('MEDIA_SAVE_FILE_ERROR', 'Error saving the file'),
            'load_more' => wp_i18n('MEDIA_LOAD_MORE', 'Load more'),
        ];
        ?>
        <script>
        (function() {
            var mLabels = <?php echo json_encode($modal_labels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var modal = document.getElementById("wp-media-modal");
            var openBtn = document.getElementById("wp-btn-open-media");
            var closeBtn = document.getElementById("wp-media-close");
            var cancelBtn = document.getElementById("wp-media-cancel");
            var insertBtn = document.getElementById("wp-media-insert");
            var modalList = document.getElementById("wp-modal-list");
            var selectedFile = null;

            var tabLib = document.getElementById("tab-btn-library");
            var tabUp = document.getElementById("tab-btn-upload");
            var viewLib = document.getElementById("wp-tab-content-library");
            var viewUp = document.getElementById("wp-tab-content-upload");

            function positionButton() {
                var btnContainer = document.getElementById("wp-media-btn-container");
                var editorBox = document.querySelector(".tox-tinymce") || document.getElementById("post-content");
                if (btnContainer && editorBox && editorBox.parentNode) {
                    editorBox.parentNode.insertBefore(btnContainer, editorBox);
                }
            }
            setTimeout(positionButton, 200);

            tabLib.addEventListener("click", function() {
                tabLib.classList.add("active");
                tabUp.classList.remove("active");
                viewLib.style.display = "block";
                viewUp.style.display = "none";
            });

            tabUp.addEventListener("click", function() {
                tabUp.classList.add("active");
                tabLib.classList.remove("active");
                viewUp.style.display = "flex";
                viewLib.style.display = "none";
            });

            var mediaOffset = 0;

            function escHtml(value) {
                return String(value).replace(/[&<>"']/g, function (ch) {
                    return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch];
                });
            }

            function removeLoadMore() {
                var old = modalList.querySelector(".wp-modal-more");
                if (old) old.remove();
            }

            function loadLibrary(autoSelectName, append) {
                if (!append) {
                    mediaOffset = 0;
                    modalList.innerHTML = "<p style='grid-column: 1/-1; text-align:center;'>" + mLabels.library_loading + "</p>";
                    insertBtn.disabled = true;
                }
                removeLoadMore();

                fetch("upload.php?action=wp_simple_media_list&limit=100&offset=" + mediaOffset
                    + (autoSelectName && !append ? "&focus=" + encodeURIComponent(autoSelectName) : ""))
                    .then(function(r) {
                        if (!r.ok) throw new Error("HTTP " + r.status);
                        return r.json();
                    })
                    .then(data => {
                        if (!append) modalList.innerHTML = "";
                        var files = data.files || [];
                        if (!files.length && !append) {
                            modalList.innerHTML = "<p style='grid-column: 1/-1; text-align:center;'>" + mLabels.no_uploads + "</p>";
                            return;
                        }

                        files.forEach(file => {
                            var item = document.createElement("div");
                            item.className = "wp-modal-item";

                            var label = file.display || ((file.path || "") + file.name);
                            var safeLabel = escHtml(label);
                            var safeUrl = escHtml(file.url);
                            var safeThumb = escHtml(file.thumb || file.url);

                            var preview = file.type === "image"
                                ? `<img src="${safeThumb}" style="width:100%; height:80px; object-fit:cover; border-radius:3px;" onerror="this.src='${safeUrl}'" alt="${escHtml(file.alt || file.name)}">`
                                : `<div style="height:80px; background:var(--wp-content-bg); display:flex; align-items:center; justify-content:center; font-weight:bold; font-size:13px; color:var(--wp-text-muted);">${escHtml(String(file.ext || "").toUpperCase())}</div>`;

                            item.innerHTML = `
                                ${preview}
                                <div style="font-size:11px; margin-top:6px; word-break:break-all; line-height:1.2; max-height:26px; overflow:hidden;" title="${safeLabel}">${safeLabel}</div>
                            `;

                            function selectThis() {
                                modalList.querySelectorAll(".wp-modal-item").forEach(function (el) { el.classList.remove("selected"); });
                                item.classList.add("selected");
                                selectedFile = file;
                                insertBtn.disabled = false;
                            }

                            item.addEventListener("click", selectThis);
                            if (autoSelectName && file.name === autoSelectName) selectThis();

                            modalList.appendChild(item);
                        });

                        mediaOffset += files.length;
                        if (data.has_more) {
                            var more = document.createElement("button");
                            more.type = "button";
                            more.className = "button wp-modal-more";
                            more.textContent = mLabels.load_more;
                            more.style.cssText = "grid-column:1/-1; justify-self:center; margin:8px 0; cursor:pointer;";
                            more.addEventListener("click", function () { loadLibrary(null, true); });
                            modalList.appendChild(more);
                        }
                    })
                    .catch(() => {
                        if (append) return;
                        modalList.innerHTML = "<p style='grid-column: 1/-1; text-align:center; color:var(--wp-danger);'>" + mLabels.list_error + "</p>";
                    });
            }

            var modalDropzone = document.getElementById("wp-modal-dropzone");
            var modalFileInput = document.getElementById("wp-modal-file-input");

            modalDropzone.addEventListener("click", function() { modalFileInput.click(); });
            modalDropzone.addEventListener("dragover", function(e) { e.preventDefault(); });
            modalDropzone.addEventListener("drop", function(e) {
                e.preventDefault();
                if (e.dataTransfer.files.length > 0) uploadModalFile(e.dataTransfer.files[0]);
            });

            modalFileInput.addEventListener("change", function() {
                if (this.files.length > 0) uploadModalFile(this.files[0]);
            });

            function uploadModalFile(file) {
                var pWrap = document.getElementById("wp-modal-pwrap");
                var pBar = document.getElementById("wp-modal-pbar");
                pWrap.style.display = "block";
                pBar.style.width = "0%";

                var formData = new FormData();
                formData.append("file", file);
                formData.append("sp_nonce", "<?php echo sp_e(sp_nonce('media_upload')); ?>");

                var xhr = new XMLHttpRequest();
                xhr.open("POST", "upload.php?action=wp_simple_async_upload");
                xhr.upload.onprogress = function(e) {
                    if (e.lengthComputable) pBar.style.width = ((e.loaded / e.total) * 100) + "%";
                };
                xhr.onload = function() {
                    pBar.style.width = "100%";
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (res.status === "success") {
                            pWrap.style.display = "none";
                            tabLib.click();
                            loadLibrary(res.file.name);
                        } else {
                            alert(mLabels.save_error.replace('%s', res.message));
                            pWrap.style.display = "none";
                        }
                    } catch(err) {
                        alert(mLabels.save_file_error);
                        pWrap.style.display = "none";
                    }
                };
                xhr.onerror = function() {
                    pWrap.style.display = "none";
                    alert(mLabels.save_file_error);
                };
                xhr.send(formData);
            }

            if (openBtn) {
                openBtn.addEventListener("click", function() {
                    modal.style.display = "flex";
                    selectedFile = null;
                    tabLib.click();
                    loadLibrary();
                });
            }

            if (closeBtn) closeBtn.addEventListener("click", function() { modal.style.display = "none"; });
            if (cancelBtn) cancelBtn.addEventListener("click", function() { modal.style.display = "none"; });

            if (insertBtn) {
                insertBtn.addEventListener("click", function() {
                    if (!selectedFile) return;

                    var videoExts = ["mp4", "webm", "mov", "avi", "mkv"];
                    var audioExts = ["mp3", "wav", "ogg", "flac", "m4a"];
                    var ext = String(selectedFile.ext || "").toLowerCase();
                    var html;

                    if (selectedFile.type === "image") {
                        html = `<img src="${escHtml(selectedFile.url)}" alt="${escHtml(selectedFile.alt || selectedFile.name)}" />`;
                    } else if (videoExts.indexOf(ext) !== -1) {
                        html = `<video controls preload="metadata" src="${escHtml(selectedFile.url)}"></video>`;
                    } else if (audioExts.indexOf(ext) !== -1) {
                        html = `<audio controls preload="metadata" src="${escHtml(selectedFile.url)}"></audio>`;
                    } else {
                        html = `<a href="${escHtml(selectedFile.url)}" target="_blank">${escHtml(selectedFile.name)}</a>`;
                    }

                    var postContent = document.getElementById("post-content");

                    if (typeof tinymce !== "undefined" && tinymce.get("post-content")) {
                        tinymce.get("post-content").insertContent(html);
                    } else if (typeof CKEDITOR !== "undefined" && CKEDITOR.instances["post-content"]) {
                        CKEDITOR.instances["post-content"].insertHtml(html);
                    } else if (postContent) {
                        postContent.value += html;
                    }

                    modal.style.display = "none";
                });
            }
        })();
        </script>
        <?php
    }
    add_action('edit-extras', 'wp_simple_render_edit_media_modal');
}