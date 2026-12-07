<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------

/**
 * Soft schema helpers for module install / last-updated timestamps.
 *
 * Core historically stored no install or upgrade times on cms_modules.
 * Module Manager adds nullable install_date / modified_date columns when needed,
 * and ModuleOperations records them going forward. Existing rows stay NULL
 * (shown as unknown) until the module is reinstalled or upgraded.
 */
class modmgr_module_dates
{
    /**
     * @var bool|null
     */
    private static $_has_columns = null;

    /**
     * Whether the modules table has install_date and modified_date.
     *
     * @return bool
     */
    public static function has_date_columns()
    {
        if( self::$_has_columns !== null ) return self::$_has_columns;

        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $normalized = array();

        // Prefer DataDictionary MetaColumns; fall back to SHOW COLUMNS.
        try {
            $dict = NewDataDictionary($db);
            $cols = $dict->MetaColumns($table);
            if( is_array($cols) ) {
                foreach( array_keys($cols) as $col ) {
                    $normalized[] = strtolower((string)$col);
                }
            }
        }
        catch( \Throwable $e ) {
            $normalized = array();
        }

        if( !count($normalized) ) {
            $rs = $db->Execute('SHOW COLUMNS FROM '.$table);
            while( $rs && ($row = $rs->FetchRow()) ) {
                $field = isset($row['Field']) ? $row['Field'] : (isset($row['field']) ? $row['field'] : null);
                if( $field ) $normalized[] = strtolower((string)$field);
            }
        }

        self::$_has_columns = in_array('install_date', $normalized, true)
            && in_array('modified_date', $normalized, true);
        return self::$_has_columns;
    }

    /**
     * Idempotently add install_date / modified_date to the modules table.
     *
     * @return bool True when columns exist after the call
     */
    public static function ensure_schema()
    {
        if( self::has_date_columns() ) return true;

        $db = CmsApp::get_instance()->GetDb();
        $dict = NewDataDictionary($db);
        $table = CMS_DB_PREFIX.'modules';

        // Match module_deps / other core datetime columns (ADOdb "T" = datetime).
        $sqlarray = $dict->AddColumnSQL($table, 'install_date T');
        if( is_array($sqlarray) && count($sqlarray) ) {
            $dict->ExecuteSQLArray($sqlarray);
        }
        $sqlarray = $dict->AddColumnSQL($table, 'modified_date T');
        if( is_array($sqlarray) && count($sqlarray) ) {
            $dict->ExecuteSQLArray($sqlarray);
        }

        self::$_has_columns = null;
        $ok = self::has_date_columns();
        if( $ok ) {
            \CMSMS\internal\global_cache::clear('modules');
        }
        return $ok;
    }

    /**
     * Normalize a DB datetime / empty value to a displayable string or null.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function normalize_db_datetime($value)
    {
        if( $value === null || $value === false ) return null;
        $value = trim((string)$value);
        if( $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00' ) {
            return null;
        }
        return $value;
    }
}
