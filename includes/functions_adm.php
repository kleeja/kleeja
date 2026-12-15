<?php
/**
 *
 * @package adm
 * @copyright (c) 2007 Kleeja.net
 * @license ./docs/license.txt
 *
 */

//no for directly open
if (!defined('IN_COMMON')) {
    exit();
}

/**
 * Print cp error function handler
 *
 * For admin
 * @param string      $msg
 * @param bool|string $navigation show navigation menu, or a link to redirect to
 * @param string      $title
 * @param bool        $exit
 * @param bool|string $redirect
 * @param int         $rs
 * @param string      $style
 */
function kleeja_admin_err(
    string $msg,
    bool|string $navigation = true,
    string $title = '',
    bool $exit = true,
    bool|string $redirect = false,
    int $rs = 3,
    string $style = 'admin_err',
): void {
    global $text, $tpl, $SHOW_LIST, $adm_extensions, $adm_extensions_menu;
    global $STYLE_PATH_ADMIN, $lang, $olang, $SQL, $MINI_MENU;

    if (is_string($navigation)) {
        $redirect = $navigation;
    }

    extract(runHook('kleeja_admin_err_func', get_defined_vars()));

    //Exception for ajax
    if (ig('_ajax_')) {
        $text =
            $msg .
            ($redirect
                ? "\n" .
                    '<script type="text/javascript">setTimeout(function () { get_kleeja_link(' .
                    kleeja_js_string(str_replace('&amp;', '&', (string) $redirect)) .
                    '); }, ' .
                    $rs * 1000 .
                    ');</script>'
                : '');
        echo_ajax(1, $tpl->display($style));
        $SQL->close();

        exit();
    }

    // assign {text} in err template
    $text = $msg . ($redirect ? redirect($redirect, header: false, exit: false, sec: $rs, return: true) : '');
    $SHOW_LIST = $navigation;

    //header
    echo $tpl->display('admin_header');
    //show tpl
    echo $tpl->display($style);
    //footer
    echo $tpl->display('admin_footer');

    if ($exit) {
        $SQL->close();

        exit();
    }
}

/**
 * Print information message on admin panel
 *
 * @adm
 * @param string      $msg        information message
 * @param bool|string $navigation show navigation menu, or a link to redirect to
 * @param string      $title      information heading title
 * @param bool        $exit       if true, then halt after message
 * @param bool|string $redirect   a link to redirect after showing the message, or false
 * @param int         $rs         delay the redirect in seconds
 */
function kleeja_admin_info(
    string $msg,
    bool|string $navigation = true,
    string $title = '',
    bool $exit = true,
    bool|string $redirect = false,
    int $rs = 2,
): void {
    extract(runHook('kleeja_admin_info_func', get_defined_vars()));

    kleeja_admin_err($msg, $navigation, $title, $exit, $redirect, $rs, 'admin_info');
}

/**
 * generate a filter..
 * @adm
 * @param  string       $type   filter type
 * @param  string       $value  filter value
 * @param  int          $time   filter time, 0 for now
 * @param  int          $user   user Id, 0 for the current user
 * @param  string       $status filter status
 * @param  string       $uid    filter unique id, empty to generate one
 * @return string|false the filter unique id, or false when the insertion failed
 */
function insert_filter(
    string $type,
    string $value,
    int $time = 0,
    int $user = 0,
    string $status = '',
    string $uid = '',
): string|false {
    global $SQL, $dbprefix, $userinfo;

    $user = !$user ? $userinfo['id'] : $user;
    $time = !$time ? time() : $time;
    $uid = $uid ? $uid : uniqid();

    $insert_query = [
        'INSERT' => 'filter_uid, filter_type ,filter_value ,filter_time ,filter_user, filter_status',
        'INTO' => "{$dbprefix}filters",
        'VALUES' => ':uid, :type, :value, :time, :user, :status',
        'BIND' => [
            'uid' => $uid,
            'type' => kleeja_html_encode($type),
            'value' => kleeja_html_encode($value),
            'time' => $time,
            'user' => (int) $user,
            'status' => kleeja_html_encode($status),
        ],
    ];
    extract(runHook('insert_sql_insert_filter_func', get_defined_vars()));

    $SQL->build($insert_query);

    return $SQL->insert_id() ? $uid : false;
}

/**
 * Update filter value..
 *
 * @param  int|string $id_or_uid     Number of filter_id or the unique id string of filter_uid
 * @param  string     $value         The modified value of filter
 * @param  string     $filter_type   if given, use it with sql where
 * @param  string     $filter_status if given, update the filter status
 * @param  int        $user_id
 * @return bool
 */
function update_filter(
    int|string $id_or_uid,
    string $value,
    string $filter_type = 'general',
    string $filter_status = '',
    int $user_id = 0,
): bool {
    global $SQL, $dbprefix;

    $by_id = strval(intval($id_or_uid)) === strval($id_or_uid);

    $update_query = [
        'UPDATE' => "{$dbprefix}filters",
        'SET' => 'filter_value = :value' . ($filter_status ? ', filter_status = :status' : ''),
        'WHERE' =>
            ($by_id ? 'filter_id = :id' : 'filter_uid = :id') .
            ($filter_type ? ' AND filter_type = :type' : '') .
            ($user_id ? ' AND filter_user = :user' : ''),
        'BIND' => [
            'value' => kleeja_html_encode($value),
            'status' => kleeja_html_encode($filter_status),
            'id' => $by_id ? (int) $id_or_uid : kleeja_html_encode($id_or_uid),
            'type' => kleeja_html_encode($filter_type),
            'user' => $user_id,
        ],
    ];

    extract(runHook('update_filter_func', get_defined_vars()));

    $SQL->build($update_query);

    if ($SQL->affected()) {
        return true;
    }

    return false;
}

/**
 * a column of the filters table to find the filters by, it is put in the query as it is, so only these are allowed
 *
 * @param  string $column
 * @param  string $default used when $column is not one of them
 * @return string
 */
function valid_filter_column(string $column, string $default): string
{
    return in_array($column, ['filter_id', 'filter_uid', 'filter_user', 'filter_status'], true) ? $column : $default;
}

/**
 * Get filter from db..
 *
 * @param  string $item        The value of $get_by, to get the filter depend on it
 * @param  string $filter_type if given, use it with sql where
 * @param  bool   $just_value  If true the return value should be just filter_value otherwise all filter rows
 * @param  string $get_by      The name of filter column we want to get the filter value from
 * @param  int    $user_id
 * @return array|string|false the filter row, or just its value, or false when it is not found
 */
function get_filter(
    string $item,
    string $filter_type = '',
    bool $just_value = false,
    string $get_by = 'filter_uid',
    int $user_id = 0,
): array|string|false {
    global $dbprefix, $SQL;

    $get_by = valid_filter_column($get_by, 'filter_uid');

    $query = [
        'SELECT' => $just_value ? 'f.filter_value' : 'f.*',
        'FROM' => "{$dbprefix}filters f",
        'WHERE' =>
            "f.{$get_by} = :item" .
            ($filter_type ? ' AND f.filter_type = :type' : '') .
            ($user_id ? ' AND f.filter_user = :user' : ''),
        'BIND' => [
            'item' => $get_by === 'filter_id' ? intval($item) : kleeja_html_encode($item),
            'type' => kleeja_html_encode($filter_type),
            'user' => $user_id,
        ],
    ];

    extract(runHook('get_filter_func', get_defined_vars()));

    $result = $SQL->build($query);
    $v = $SQL->fetch($result);

    $SQL->freeresult($result);

    if ($v === false) {
        return false;
    }

    if ($just_value) {
        return $v['filter_value'];
    }

    return $v;
}

/**
 * check if filter exists or not
 *
 * @param  string    $item        The value of $get_by, to find the filter depend on it
 * @param  string    $get_by      The name of filter column we want to get the filter from
 * @param  string    $filter_type
 * @param  int       $user_id
 * @return int|false
 */
function filter_exists(
    string $item,
    string $get_by = 'filter_id',
    string $filter_type = '',
    int $user_id = 0,
): int|false {
    global $dbprefix, $SQL;

    $get_by = valid_filter_column($get_by, 'filter_id');

    $query = [
        'SELECT' => 'f.filter_id',
        'FROM' => "{$dbprefix}filters f",
        'WHERE' =>
            "f.{$get_by} = :item" .
            ($filter_type ? ' AND f.filter_type = :type' : '') .
            ($user_id ? ' AND f.filter_user = :user' : ''),
        'BIND' => [
            'item' => $get_by === 'filter_id' ? intval($item) : kleeja_html_encode($item),
            'type' => kleeja_html_encode($filter_type),
            'user' => $user_id,
        ],
    ];

    extract(runHook('filter_exists_func', get_defined_vars()));

    $result = $SQL->build($query);

    return $SQL->num_rows($result);
}

/**
 * costruct a query for the searches..
 * @adm
 * @param  mixed $search Search options, anything other than an array gives an empty query
 * @return array [WHERE of the query, values of its placeholders]
 */
function build_search_query(mixed $search): array
{
    if (!is_array($search)) {
        return ['', []];
    }

    global $SQL, $dbprefix, $config;

    $search['filename'] = !isset($search['filename']) ? '' : $search['filename'];
    $search['username'] = !isset($search['username']) ? '' : $search['username'];
    $search['than'] = !isset($search['than']) ? '' : $search['than'];
    $search['size'] = !isset($search['size']) ? '' : $search['size'];
    $search['ups'] = !isset($search['ups']) ? '' : $search['ups'];
    $search['uthan'] = !isset($search['uthan']) ? '' : $search['uthan'];
    $search['rep'] = !isset($search['rep']) ? '' : $search['rep'];
    $search['rthan'] = !isset($search['rthan']) ? '' : $search['rthan'];
    $search['lastdown'] = !isset($search['lastdown']) ? '' : $search['lastdown'];
    $search['ext'] = !isset($search['ext']) ? '' : $search['ext'];
    $search['user_ip'] = !isset($search['user_ip']) ? '' : $search['user_ip'];

    //if searched by a username
    $usernamee = '';

    if (!empty($search['username']) && (int) $config['user_system'] === 1) {
        $query = [
            'SELECT' => 'u.id',
            'FROM' => "{$dbprefix}users u",
            'WHERE' => 'u.name LIKE :name',
            'BIND' => ['name' => '%' . kleeja_html_encode($search['username']) . '%'],
        ];

        extract(runHook('qr_select_usersids_in_build_search_query', get_defined_vars()));
        $result = $SQL->build($query);
        $user_ids = [];

        while ($row = $SQL->fetch_array($result)) {
            $user_ids[] = $row['id'];
        }

        $SQL->freeresult($result);

        //no user has this name, so no files, the empty list matches nothing
        $usernamee = 'AND f.user IN (:user_ids)';
    }

    //build query
    $file_namee = $search['filename'] !== '' ? 'AND (f.real_filename LIKE :filename OR f.name LIKE :filename)' : '';
    $size_than = ' f.size ' . ((int) $search['than'] !== 1 ? '<=' : '>=') . ' :size ';
    $ups_than = $search['ups'] !== '' ? 'AND f.uploads ' . ((int) $search['uthan'] !== 1 ? '<' : '>') . ' :ups ' : '';
    $rep_than = $search['rep'] !== '' ? 'AND f.report ' . ((int) $search['rthan'] !== 1 ? '<' : '>') . ' :rep ' : '';
    $lstd_than = $search['lastdown'] !== '' ? 'AND f.last_down = :last_down ' : '';
    $exte = $search['ext'] !== '' ? 'AND f.type IN (:exts)' : '';
    $ipp = $search['user_ip'] !== '' ? 'AND f.user_ip LIKE :user_ip ' : '';

    //values of placeholders that are not in the query are skipped
    return [
        "$size_than $file_namee $ups_than $exte $rep_than $usernamee $lstd_than $ipp",
        [
            'user_ids' => $user_ids ?? [],
            'filename' => '%' . kleeja_html_encode($search['filename']) . '%',
            'size' => intval($search['size']) * 1024,
            'ups' => intval($search['ups']),
            'rep' => intval($search['rep']),
            'last_down' => time() - intval($search['lastdown']) * (24 * 60 * 60),
            'exts' => explode(',', kleeja_html_encode($search['ext'])),
            'user_ip' => '%' . kleeja_html_encode($search['user_ip']) . '%',
        ],
    ];
}

/**
 * To re-count the total files, without making the server goes down haha
 * @param  bool      $files
 * @param  int       $start
 * @return int|false
 */
function sync_total_files(bool $files = true, int $start = 0): int|false
{
    global $SQL, $dbprefix;

    $query = [
        'SELECT' => 'MIN(f.id) as min_file_id, MAX(f.id) as max_file_id',
        'FROM' => "{$dbprefix}files f",
    ];

    //!files == images
    $img_types = ['gif', 'jpg', 'png', 'bmp', 'jpeg', 'GIF', 'JPG', 'PNG', 'BMP', 'JPEG'];
    $query['WHERE'] = 'f.type' . ($files ? ' NOT' : '') . ' IN (:img_types)';
    $query['BIND'] = ['img_types' => $img_types];

    $result = $SQL->build($query);
    $v = $SQL->fetch($result);
    $SQL->freeresult($result);

    //if no data, turn them to number
    $min_id = (int) $v['min_file_id'];
    //    $max_id = (int) $v['max_file_id'];

    //every time batch
    $batch_size = 1500;

    //no start? start = min
    $first_loop = !$start ? true : false;
    $start = !$start ? $min_id : $start;
    $end = $start + $batch_size;

    //now lets get this step's files number
    unset($v, $result);

    $query['SELECT'] = 'COUNT(f.id) as num_files';
    $query['WHERE'] .= ' AND f.id BETWEEN :start AND :end';
    $query['BIND'] += ['start' => $start, 'end' => $end];

    $result = $SQL->build($query);
    $v = $SQL->fetch($result);
    $SQL->freeresult($result);

    $this_step_count = $v['num_files'];

    if ((int) $this_step_count === 0) {
        return false;
    }

    //update stats table

    $update_query = [
        'UPDATE' => "{$dbprefix}stats",
    ];

    //make it zero, firstly
    if ($first_loop) {
        $update_query['SET'] = ($files ? 'files' : 'imgs') . '= 0';
        $SQL->build($update_query);
    }

    $update_query['SET'] = ($files ? 'files' : 'imgs') . '=' . ($files ? 'files' : 'imgs') . ' + :count';
    $update_query['BIND'] = ['count' => (int) $this_step_count];
    $SQL->build($update_query);

    return $end;
}

/**
 * get the *right* now number of the given stat fro stats table
 * @param  string $name Stat name
 * @return int
 */
function get_actual_stats(string $name): int
{
    global $dbprefix, $SQL;

    $query = [
        'SELECT' => 's.' . $name,
        'FROM' => "{$dbprefix}stats s",
    ];

    $result = $SQL->build($query);
    $v = $SQL->fetch($result);

    extract(runHook('get_actual_stats_func', get_defined_vars()));

    $SQL->freeresult($result);

    return $v[$name];
}

/**
 * check wether a start box is hidden or not
 * @param  string $name box name
 * @return bool
 */
function adm_is_start_box_hidden(string $name): bool
{
    global $config;

    if (!isset($config['hidden_start_boxes'])) {
        add_config('hidden_start_boxes', '');

        return false;
    }

    static $boxes;

    if (empty($boxes)) {
        $boxes = explode(':', $config['hidden_start_boxes']);
        $boxes = array_filter($boxes);
    }

    extract(runHook('adm_start_boxes_func', get_defined_vars()));

    return in_array($name, $boxes);
}

function split_plugin_name_from_version(string $fileName): ?array
{
    $baseName = pathinfo($fileName, PATHINFO_FILENAME);

    if (preg_match('/^(.+?)-v?(\d.*)$/', $baseName, $matches)) {
        return [
            'name' => str_replace('-', '_', $matches[1]),
            'version' => $matches[2],
        ];
    }

    return null;
}

/**
 * Locate the single root plugin folder inside an open zip archive and collect its entry names.
 * @param  ZipArchive $zip
 * @return array|null ['folder' => string, 'entries' => string[]], or null on invalid layout
 */
function find_plugin_zip_entries(ZipArchive $zip): ?array
{
    $roots = [];
    $entries_by_root = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $raw_entry = (string) $zip->getNameIndex($i);
        $normalized = str_replace('\\', '/', $raw_entry);
        $normalized = preg_replace('#^(?:\./)+#', '', ltrim($normalized, '/'));

        if ($normalized === '' || $normalized === '__MACOSX' || str_starts_with($normalized, '__MACOSX/')) {
            continue;
        }

        $is_dir = str_ends_with($normalized, '/');
        $parts = explode('/', rtrim($normalized, '/'));

        if (in_array('..', $parts, true)) {
            return null;
        }

        if (!$is_dir && sizeof($parts) === 2 && $parts[1] === 'init.php') {
            $roots[$parts[0]] = true;
        }

        if ($parts[0] !== '') {
            $entries_by_root[$parts[0]][] = $raw_entry;
        }
    }

    if (sizeof($roots) !== 1) {
        return null;
    }

    $folder = (string) array_key_first($roots);

    if (!kleeja_is_folder_name($folder)) {
        return null;
    }

    return [
        'folder' => $folder,
        'entries' => $entries_by_root[$folder],
    ];
}

/**
 * Extract a plugin zip archive into the plugins folder and verify its layout.
 * @param  string      $zip_path       Path to the zip archive
 * @param  string|null $plugin_name    Target plugin folder name, or null to derive from archive
 * @param  string|null $plugins_folder Target plugins directory, defaults to PATH . KLEEJA_PLUGINS_FOLDER
 * @return bool
 */
function extract_plugin_zip(string $zip_path, ?string $plugin_name = null, ?string $plugins_folder = null): bool
{
    if (!class_exists('ZipArchive')) {
        return false;
    }

    $zip = new ZipArchive();

    if ($zip->open($zip_path) !== true) {
        return false;
    }

    // Inspect entries before extracting so flat or malformed zips don't spill into plugins/
    $archive = find_plugin_zip_entries($zip);

    if ($archive === null) {
        $zip->close();

        return false;
    }

    $extracted_folder = $archive['folder'];

    if ($plugin_name === null) {
        $plugin_name_and_version = split_plugin_name_from_version($extracted_folder);
        $plugin_name = is_array($plugin_name_and_version) ? $plugin_name_and_version['name'] : $extracted_folder;
    }

    if (!kleeja_is_folder_name($plugin_name)) {
        $zip->close();

        return false;
    }

    $plugins_folder = rtrim(
        $plugins_folder ?? PATH . (defined('KLEEJA_PLUGINS_FOLDER') ? KLEEJA_PLUGINS_FOLDER : 'plugins'),
        '/\\',
    );
    $target_existed_before = file_exists($plugins_folder . '/' . $plugin_name);
    $extracted = $zip->extractTo($plugins_folder, $archive['entries']);
    $zip->close();

    if (!$extracted) {
        return false;
    }

    $old_path = $plugins_folder . '/' . $extracted_folder;
    $new_path = $plugins_folder . '/' . $plugin_name;

    if ($extracted_folder === $plugin_name) {
        if (!is_file($new_path . '/init.php') && !$target_existed_before && is_dir($new_path)) {
            kleeja_unlink($new_path);
        }

        return is_file($new_path . '/init.php');
    }

    if (!is_file($old_path . '/init.php')) {
        if (is_dir($old_path)) {
            kleeja_unlink($old_path);
        }

        return false;
    }

    $tmp_backup = null;

    if (file_exists($new_path)) {
        $tmp_backup = $plugins_folder . '/' . $plugin_name . '_tmp_backup_' . str_replace('.', '', uniqid('', true));

        if (!rename($new_path, $tmp_backup)) {
            $tmp_backup = null;
        }
    }

    if (!rename($old_path, $new_path)) {
        if ($tmp_backup !== null && file_exists($tmp_backup)) {
            rename($tmp_backup, $new_path);
        }

        if (is_dir($old_path)) {
            kleeja_unlink($old_path);
        }

        return false;
    }

    if ($tmp_backup !== null && file_exists($tmp_backup)) {
        kleeja_unlink($tmp_backup);
    }

    return is_file($new_path . '/init.php');
}

/**
 * A text of a help guide in the admin language,
 * plugins can give a plain text or its translations, like ['en' => 'Hello', 'ar' => 'مرحبا']
 * @param  mixed  $text
 * @return string
 */
function adm_help_text(mixed $text): string
{
    global $config;

    if (!is_array($text)) {
        return (string) $text;
    }

    foreach ([$config['language'], 'en'] as $language) {
        if (isset($text[$language]) && is_scalar($text[$language])) {
            return (string) $text[$language];
        }
    }

    $first = reset($text);

    return is_scalar($first) ? (string) $first : '';
}

/**
 * A section of a help guide built from the language of help.php, its items are numbered keys
 * like HELP_FILES_TIP_1, HELP_FILES_TIP_2 .. and its title, if it has its own, is HELP_FILES_TIP_TITLE
 * @param  string $guide_key the keys prefix of the guide, like HELP_FILES
 * @param  string $section   the section type, or type:NAME to read other keys, like features:DAILY
 * @return array
 */
function adm_help_lang_section(string $guide_key, string $section): array
{
    global $lang;

    $names = [
        'features' => 'FEATURE',
        'steps' => 'STEP',
        'tips' => 'TIP',
        'warnings' => 'WARNING',
        'faq' => 'FAQ',
        'text' => 'TEXT',
    ];

    [$type, $name] = array_pad(explode(':', $section, 2), 2, '');
    $prefix = $guide_key . '_' . ($name !== '' ? $name : $names[$type] ?? strtoupper($type));

    $built = ['type' => $type, 'title' => $lang[$prefix . '_TITLE'] ?? '', 'items' => []];

    if ($type === 'text') {
        $built['text'] = $lang[$prefix] ?? '';

        return $built;
    }

    for ($n = 1; isset($lang[$prefix . ($type === 'faq' ? '_Q_' : '_') . $n]); $n++) {
        $built['items'][] =
            $type === 'faq'
                ? ['q' => $lang[$prefix . '_Q_' . $n], 'a' => $lang[$prefix . '_A_' . $n] ?? '']
                : $lang[$prefix . '_' . $n];
    }

    return $built;
}

/**
 * Make a help guide ready for the template, whether Kleeja or a plugin wrote it
 * @param  string $id
 * @param  array  $guide  see the guide of plugin developers on the help page
 * @param  array  $groups the groups of guides, a guide of an unknown group goes to the plugins
 * @return array
 */
function adm_help_prepare_guide(string $id, array $guide, array $groups): array
{
    global $config, $lang;

    $section_icons = [
        'features' => 'list-check',
        'steps' => 'list-ol',
        'tips' => 'lightbulb',
        'warnings' => 'triangle-exclamation',
        'faq' => 'circle-question',
        'code' => 'code',
        'text' => '',
    ];

    $sections = [];

    foreach ((array) ($guide['sections'] ?? []) as $section) {
        if (!is_array($section)) {
            continue;
        }

        $type = isset($section_icons[$section['type'] ?? '']) ? $section['type'] : 'features';
        $items = (array) ($section['items'] ?? []);

        //a list for each language, instead of a list of translated items
        if (sizeof($items) && array_values($items) !== $items) {
            $items = (array) ($items[$config['language']] ?? ($items['en'] ?? reset($items)));
        }

        foreach ($items as $n => $item) {
            $items[$n] =
                $type === 'faq'
                    ? ['q' => adm_help_text($item['q'] ?? ''), 'a' => adm_help_text($item['a'] ?? '')]
                    : ['text' => adm_help_text($item)];
        }

        $items = array_values(
            array_filter($items, fn($item) => ($item['text'] ?? '') !== '' || ($item['q'] ?? '') !== ''),
        );
        $text = adm_help_text($section['text'] ?? '');
        $code = adm_help_text($section['code'] ?? '');

        if (!sizeof($items) && $text === '' && $code === '') {
            continue;
        }

        $title = adm_help_text($section['title'] ?? '');

        $sections[] = [
            'type' => $type,
            'title' => $title !== '' || $type === 'text' ? $title : $lang['HELP_SECTION_' . strtoupper($type)],
            'icon' => $section_icons[$type],
            'items' => $items,
            'text' => $text,
            'code' => kleeja_html_encode($code),
            'aside' => in_array($type, ['tips', 'warnings']),
        ];
    }

    $link = (string) ($guide['link'] ?? '');

    return [
        'id' => preg_replace('/[^a-z0-9_-]/i', '', $id),
        'group' => isset($groups[$guide['group'] ?? '']) ? $guide['group'] : 'plugins',
        'icon' => preg_replace('/[^a-z0-9-]/', '', (string) ($guide['icon'] ?? '')) ?: 'puzzle-piece',
        'image' => (string) ($guide['image'] ?? ''),
        'title' => adm_help_text($guide['title'] ?? '') ?: $id,
        'intro' => adm_help_text($guide['intro'] ?? ''),
        'badge' => adm_help_text($guide['badge'] ?? ''),
        'page' => (string) ($guide['page'] ?? ''),
        'link' => $link,
        'link_title' => adm_help_text($guide['link_title'] ?? '') ?: $lang['HELP_OPEN_PAGE'],
        'sections' => $sections,
    ];
}

/**
 * whether a name from the request is the name of one folder in styles/ or plugins/:
 * letters, digits, _ - and dots, never "." or ".." or a path
 * @param  string $name the name of a style or a plugin
 * @return bool
 */
function kleeja_is_folder_name(string $name): bool
{
    return preg_match('/^[a-z0-9_\-][a-z0-9_\-.]*$/iD', $name) === 1;
}
