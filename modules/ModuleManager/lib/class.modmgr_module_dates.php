<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------

/**
 * Soft schema helpers for module install / last-updated timestamps.
 *
 * Core historically stored no install or upgrade times on cms_modules.
 * Module Manager adds nullable install_date / modified_date columns when needed,
 * and ModuleOperations records them going forward.
 *
 * Existing NULL rows are backfilled from local filesystem evidence when possible
 * and persisted so later Installed tab loads stay stable. Unknown is shown only
 * when no usable date exists.
 */
class modmgr_module_dates
{
    /**
     * @var bool|null
     */
    private static $_has_columns = null;

    /**
     * @var bool|null
     */
    private static $_has_src_columns = null;

    /**
     * Whether the modules table has install_date and modified_date.
     *
     * @return bool
     */
    public static function has_date_columns()
    {
        if( self::$_has_columns !== null ) return self::$_has_columns;

        $normalized = self::column_names();
        self::$_has_columns = in_array('install_date', $normalized, true)
            && in_array('modified_date', $normalized, true);
        return self::$_has_columns;
    }

    /**
     * Whether optional source columns exist.
     *
     * @return bool
     */
    public static function has_source_columns()
    {
        if( self::$_has_src_columns !== null ) return self::$_has_src_columns;
        $normalized = self::column_names();
        self::$_has_src_columns = in_array('install_date_src', $normalized, true)
            && in_array('modified_date_src', $normalized, true);
        return self::$_has_src_columns;
    }

    /**
     * @return array
     */
    private static function column_names()
    {
        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $normalized = array();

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
        return $normalized;
    }

    /**
     * Return SQL type for a modules-table column, or null if missing.
     *
     * @param string $column
     * @return string|null
     */
    private static function column_sql_type($column)
    {
        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $rs = $db->Execute('SHOW COLUMNS FROM '.$table.' LIKE '.$db->qstr($column));
        if( !$rs || !$rs->RecordCount() ) return null;
        $row = $rs->FetchRow();
        return isset($row['Type']) ? strtolower((string)$row['Type']) : null;
    }

    /**
     * Idempotently add date columns to the modules table.
     *
     * @return bool True when date columns exist after the call
     */
    public static function ensure_schema()
    {
        $db = CmsApp::get_instance()->GetDb();
        $dict = NewDataDictionary($db);
        $table = CMS_DB_PREFIX.'modules';

        if( !self::has_date_columns() ) {
            $sqlarray = $dict->AddColumnSQL($table, 'install_date DT');
            if( is_array($sqlarray) && count($sqlarray) ) {
                $dict->ExecuteSQLArray($sqlarray);
            }
            $sqlarray = $dict->AddColumnSQL($table, 'modified_date DT');
            if( is_array($sqlarray) && count($sqlarray) ) {
                $dict->ExecuteSQLArray($sqlarray);
            }
            self::$_has_columns = null;
        }

        foreach( array('install_date', 'modified_date') as $col ) {
            $type = self::column_sql_type($col);
            if( $type && strpos($type, 'time') === 0 && strpos($type, 'timestamp') === false && strpos($type, 'datetime') === false ) {
                $db->Execute('ALTER TABLE '.$table.' MODIFY COLUMN '.$col.' DATETIME NULL');
            }
        }

        if( self::has_date_columns() && !self::has_source_columns() ) {
            $sqlarray = $dict->AddColumnSQL($table, 'install_date_src C(16)');
            if( is_array($sqlarray) && count($sqlarray) ) {
                $dict->ExecuteSQLArray($sqlarray);
            }
            $sqlarray = $dict->AddColumnSQL($table, 'modified_date_src C(16)');
            if( is_array($sqlarray) && count($sqlarray) ) {
                $dict->ExecuteSQLArray($sqlarray);
            }
            self::$_has_src_columns = null;
        }

        self::$_has_columns = null;
        self::$_has_src_columns = null;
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

    /**
     * Load current date fields keyed by module name.
     *
     * @return array
     */
    public static function load_all_dates()
    {
        $out = array();
        if( !self::has_date_columns() ) return $out;

        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $fields = 'module_name, install_date, modified_date';
        if( self::has_source_columns() ) {
            $fields .= ', install_date_src, modified_date_src';
        }
        $rs = $db->Execute('SELECT '.$fields.' FROM '.$table);
        while( $rs && ($row = $rs->FetchRow()) ) {
            $name = isset($row['module_name']) ? $row['module_name'] : null;
            if( !$name ) continue;
            $out[$name] = array(
                'install_date' => self::normalize_db_datetime(isset($row['install_date']) ? $row['install_date'] : null),
                'modified_date' => self::normalize_db_datetime(isset($row['modified_date']) ? $row['modified_date'] : null),
                'install_date_src' => isset($row['install_date_src']) ? trim((string)$row['install_date_src']) : '',
                'modified_date_src' => isset($row['modified_date_src']) ? trim((string)$row['modified_date_src']) : '',
            );
        }
        return $out;
    }

    /**
     * Fill NULL date columns from filesystem evidence and persist the result.
     * Existing recorded timestamps are never overwritten.
     *
     * @return int Number of module rows updated
     */
    public static function backfill_missing_from_filesystem()
    {
        if( !self::ensure_schema() ) return 0;

        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $rs = $db->Execute('SELECT module_name, install_date, modified_date FROM '.$table);
        $updated = 0;

        while( $rs && ($row = $rs->FetchRow()) ) {
            $name = isset($row['module_name']) ? (string)$row['module_name'] : '';
            if( $name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name) ) continue;

            $install = self::normalize_db_datetime(isset($row['install_date']) ? $row['install_date'] : null);
            $modified = self::normalize_db_datetime(isset($row['modified_date']) ? $row['modified_date'] : null);
            if( $install && $modified ) continue;

            $evidence = self::filesystem_evidence($name);
            if( !$evidence['oldest'] && !$evidence['newest'] ) continue;

            $sets = array();
            $params = array();
            if( !$install && $evidence['oldest'] ) {
                $sets[] = 'install_date = ?';
                $params[] = date('Y-m-d H:i:s', $evidence['oldest']);
                if( self::has_source_columns() ) {
                    $sets[] = 'install_date_src = ?';
                    $params[] = 'filesystem';
                }
            }
            elseif( $install && self::has_source_columns() ) {
                $sets[] = 'install_date_src = COALESCE(NULLIF(install_date_src, \'\'), ?)';
                $params[] = 'recorded';
            }

            if( !$modified && $evidence['newest'] ) {
                $sets[] = 'modified_date = ?';
                $params[] = date('Y-m-d H:i:s', $evidence['newest']);
                if( self::has_source_columns() ) {
                    $sets[] = 'modified_date_src = ?';
                    $params[] = 'filesystem';
                }
            }
            elseif( $modified && self::has_source_columns() ) {
                $sets[] = 'modified_date_src = COALESCE(NULLIF(modified_date_src, \'\'), ?)';
                $params[] = 'recorded';
            }

            if( !count($sets) ) continue;
            $params[] = $name;
            $ok = $db->Execute('UPDATE '.$table.' SET '.implode(', ', $sets).' WHERE module_name = ?', $params);
            if( $ok ) $updated++;
        }

        if( $updated ) {
            \CMSMS\internal\global_cache::clear('modules');
        }
        return $updated;
    }

    /**
     * Oldest / newest usable file mtimes inside a module directory.
     *
     * @param string $name
     * @return array{oldest:?int,newest:?int}
     */
    public static function filesystem_evidence($name)
    {
        $out = array('oldest' => null, 'newest' => null);
        $dir = rtrim(CMS_ROOT_PATH, '/\\').DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$name;
        if( !is_dir($dir) ) return $out;

        $main = $dir.DIRECTORY_SEPARATOR.$name.'.module.php';
        if( is_file($main) ) {
            $mt = @filemtime($main);
            if( $mt ) {
                $out['newest'] = $mt;
                $out['oldest'] = $mt;
            }
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
            );
            foreach( $iterator as $file ) {
                if( !$file->isFile() ) continue;
                $base = $file->getFilename();
                if( $base === 'index.html' || $base === '.' || $base === '..' ) continue;
                $path = $file->getPathname();
                if( strpos($path, DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR) !== false ) continue;
                $mt = @$file->getMTime();
                if( !$mt ) continue;
                if( $out['oldest'] === null || $mt < $out['oldest'] ) $out['oldest'] = $mt;
                if( $out['newest'] === null || $mt > $out['newest'] ) $out['newest'] = $mt;
            }
        }
        catch( \Exception $e ) {
            debug_to_log('modmgr_module_dates filesystem scan failed for '.$name.': '.$e->getMessage());
        }

        return $out;
    }
}
