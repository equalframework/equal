<?php
/*
    This file is part of the eQual framework <https://github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/
namespace equal\data\adapt;

use equal\organic\Service;

class DataAdapterProvider extends Service implements AdapterProvider {

    /**
     * Maps each supported format alias to its adapter class.
     *
     * @var array{JSON: class-string<DataAdapter>, SQL: class-string<DataAdapter>, TXT: class-string<DataAdapter>}
     */
    const CONFIG = [
        'JSON'      => 'equal\data\adapt\DataAdapterJson',
        'SQL'       => 'equal\data\adapt\DataAdapterSql',
        'TXT'       => 'equal\data\adapt\DataAdapterTxt'
    ];

    /**
     * Provides a DataAdapter instance, according to the given content type.
     * This method supports the Content-Type syntax (type/subtype;parameter=value) along with major format aliases (JSON, SQL, TXT).
     *
     * @param   string      $content_type   The content type or the type-alias for which the DataAdapter has to be returned.
     * We try as much as possible to use standard Content-Types as defined by RFC7231 and listed by IANA (https://www.iana.org/assignments/media-types/media-types.xhtml).
     * When adaptation implies more specific distinction, we use subtype tree for distinguishing adapters.
     *
     * @return DataAdapter
     *
     * @example
     *  application/json
     *  application/sql
     *  application/xml
     *  text/plain
     *  application/sql.t-sql
     *
     */
    public function get(string $content_type): DataAdapter {
        /** @var DataAdapter|null $adapterInstance */
        $adapterInstance = null;

        if(!preg_match('/([a-zA-Z]+)\/?([-+.a-z0-9]+)?(;(.+))*/', $content_type, $matches)) {
            throw new \Exception('invalid_content_type', QN_ERROR_INVALID_PARAM);
        }

        $type = $matches[1];
        $subtype = (isset($matches[2]))?$matches[2]:'';

        // $params = $matches[4];
        if( ($type == 'application' && $subtype == 'json') || strcasecmp($type, 'JSON') == 0 ) {
            $adapterInstance = new (self::CONFIG['JSON'])();
        }
        elseif( ($type == 'application' && $subtype == 'sql') || strcasecmp($type, 'SQL') == 0 ) {
            $adapterInstance = new (self::CONFIG['SQL'])();
        }
        elseif($type == 'text' || strcasecmp($type, 'TXT') == 0) {
            $adapterInstance = new (self::CONFIG['TXT'])();
        }

        return $adapterInstance;
    }
}
