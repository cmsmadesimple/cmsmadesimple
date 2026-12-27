<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------

/**
 * Resolve a module icon URL for Module Manager admin lists.
 *
 * Prefer a local icon shipped with the module. The Forge CDN path
 * cdn.cmsmadesimple.org/modules/{Name}/icon.png is no longer reliable
 * (many official modules now return HTTP 403), so missing local files
 * fall back to the bundled ModuleManager icon instead of an empty cell.
 */
class modmgr_module_icons
{
    /**
     * Bundled ModuleManager icon used when a module has no local icon.
     *
     * @return string
     */
    public static function default_url()
    {
        return rtrim(CMS_ROOT_URL, '/').'/modules/ModuleManager/images/icon.png';
    }

    /**
     * Return a display URL for the named module.
     *
     * Installed modules should not hit the CDN: a missing local file uses
     * the default icon. Repository rows that are not on disk may try the
     * CDN URL; templates must fall back on image error.
     *
     * @param string $name Module name
     * @param bool $allow_cdn Try the Forge CDN when no local file exists
     * @return string
     */
    public static function url_for($name, $allow_cdn = false)
    {
        $local = self::local_url($name);
        if( $local ) return $local;

        if( $allow_cdn ) {
            $safe = self::safe_name($name);
            if( $safe !== '' ) {
                return 'https://cdn.cmsmadesimple.org/modules/'.rawurlencode($safe).'/icon.png';
            }
        }

        return self::default_url();
    }

    /**
     * Prefer a local icon, then a repository icon URL, then CDN/default.
     *
     * @param string $name
     * @param string $repo_icon Optional icon URL from repository JSON
     * @return string
     */
    public static function url_for_repo($name, $repo_icon = '')
    {
        $local = self::local_url($name);
        if( $local ) return $local;

        $repo_icon = trim((string)$repo_icon);
        if( $repo_icon !== '' && preg_match('#^https?://#i', $repo_icon) ) {
            return $repo_icon;
        }

        return self::url_for($name, true);
    }

    /**
     * Local filesystem path of a module icon, or null.
     *
     * @param string $name
     * @return string|null
     */
    public static function local_file($name)
    {
        $safe = self::safe_name($name);
        if( $safe === '' ) return null;

        $root = rtrim(CMS_ROOT_PATH, '/\\').DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$safe;
        $candidates = array(
            $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png',
            $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.gif',
            $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.jpg',
            $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.webp',
            $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'Icon.png',
            $root.DIRECTORY_SEPARATOR.'icon.png',
            $root.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.'icon.png',
            $root.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'icon.png',
        );

        foreach( $candidates as $path ) {
            if( is_file($path) && is_readable($path) ) return $path;
        }
        return null;
    }

    /**
     * Public URL for a local module icon, or null.
     *
     * @param string $name
     * @return string|null
     */
    public static function local_url($name)
    {
        $file = self::local_file($name);
        if( !$file ) return null;

        $root = str_replace('\\', '/', rtrim(CMS_ROOT_PATH, '/\\'));
        $norm = str_replace('\\', '/', $file);
        if( strpos($norm, $root) !== 0 ) return null;

        $rel = substr($norm, strlen($root));
        if( $rel === false || $rel === '' ) return null;
        if( $rel[0] !== '/' ) $rel = '/'.$rel;
        return rtrim(CMS_ROOT_URL, '/').$rel;
    }

    /**
     * Restrict module names to a safe directory token.
     *
     * @param string $name
     * @return string
     */
    private static function safe_name($name)
    {
        $name = trim((string)$name);
        if( $name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name) ) return '';
        return $name;
    }
}
