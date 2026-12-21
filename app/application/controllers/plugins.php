<?php

class Plugins extends Koken_Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    public function compile()
    {
        // Shutter::enable calls this with the site key when the compiled cache is missing; the console's god session may too
        if (!$this->_is_site_key() && !($this->auth && $this->auth_role === 'god')) {
            $this->error('401', 'Not authorized to perform this action.');
            return;
        }
        $this->_compile_plugins();
        exit;
    }

    public function call()
    {
        // Only the console's plugin screens call this, with the god session
        if ($this->auth && $this->auth_role === 'god') {
           [$params, $id] = $this->parse_params(func_get_args());

            $p = new Plugin();
            $p->where('path', isset($params['plugin']) ? $params['plugin'] : '')->get();

            if ($p->exists()) {
                $plugins = $this->parse_plugins();
                $info = $p->_get_plugin($plugins);
                $method = isset($params['method']) ? $params['method'] : '';
                // Koken's own handler plugins (database, key, cache, storage, email) and the methods every
                // plugin inherits or must implement as a handler are not actions
                if (!$info || !empty($info['internal']) || !isset($info['php_class_name']) || !$this->_is_plugin_action($info['php_class_name'], $method)) {
                    $this->error('404', 'Not found');
                    return;
                }
                $response = $p->run_plugin_method($method, $plugins, $params);
                if (isset($response['error'])) {
                    $this->error($response['error'], $response['message']);
                    return;
                } elseif (isset($response['koken:redirect'])) {
                    $this->redirect($response['koken:redirect']);
                } else {
                    $this->set_response_data($response);
                }
            }
        } else {
            $this->error('401', 'Not authorized to perform this action.');
            return;
        }
    }

    // A public method the plugin's own class declares, and not one of KokenPlugin's or a handler interface's
    public function _is_plugin_action($class_name, $method)
    {
        $obj = Shutter::get_php_object($class_name);
        if (!is_object($obj) || !is_string($method) || $method === '' || !is_callable(array($obj, $method))) {
            return false;
        }

        $blocked = [];
        foreach (array_merge(array('KokenPlugin'), array_values(class_implements($obj))) as $base) {
            foreach ((new ReflectionClass($base))->getMethods() as $m) {
                $blocked[] = strtolower($m->getName());
            }
        }

        return !in_array(strtolower($method), $blocked, true);
    }

    public function js()
    {
        $plugins = $this->parse_plugins();
        $js = '';

        foreach ($plugins as $plugin) {
            if ($plugin['activated']) {
                $path = FCPATH . 'storage' .
                    DIRECTORY_SEPARATOR . 'plugins' .
                    DIRECTORY_SEPARATOR . $plugin['path'] .
                    DIRECTORY_SEPARATOR . 'console' .
                    DIRECTORY_SEPARATOR . 'plugin.js';

                $tmpl = FCPATH . 'storage' .
                    DIRECTORY_SEPARATOR . 'plugins' .
                    DIRECTORY_SEPARATOR . $plugin['path'] .
                    DIRECTORY_SEPARATOR . 'console' .
                    DIRECTORY_SEPARATOR . 'plugin.tmpl.html';

                if (file_exists($path)) {
                    $tmpl = file_exists($tmpl) ? 'true' : 'false';
                    $js .= str_replace('Koken.extend(', "Koken.extend('" . $plugin['path'] . "', " . $tmpl . ', ', trim(file_get_contents($path))) . "\n";
                }
            }
        }

        $this->format = 'javascript';
        $this->set_response_data($js);
    }

    public function css()
    {
        $plugins = $this->parse_plugins();
        $css = '';
        foreach ($plugins as $plugin) {
            if ($plugin['activated']) {
                $path = FCPATH . 'storage' .
                    DIRECTORY_SEPARATOR . 'plugins' .
                    DIRECTORY_SEPARATOR . $plugin['path'] .
                    DIRECTORY_SEPARATOR . 'console' .
                    DIRECTORY_SEPARATOR . 'plugin.css';

                if (file_exists($path)) {
                    $css .= trim(file_get_contents($path)) . "\n";
                }
            }
        }

        $this->format = 'css';
        $this->set_response_data($css);
    }

    public function index()
    {
        // Plugin data holds plugin settings: not for read tokens or the site key
        if (!$this->auth || $this->auth_role == 'read' || $this->_is_site_key()) {
            $this->error('401', 'Not authorized to perform this action.');
            return;
        }

        // Installing, configuring and removing plugins is the console's job (god session)
        if ($this->method !== 'get' && $this->auth_role !== 'god') {
            $this->error('403', 'Forbidden');
            return;
        }

       [$params, $id] = $this->parse_params(func_get_args());
        $plugins = $this->parse_plugins();

        $db_config = Shutter::get_db_configuration();

        switch ($this->method) {
            case 'delete':
                $p = new Plugin();
                $p->where('id', $id)->get();

                if ($p->exists()) {
                    $p->run_plugin_method('after_uninstall', $plugins);
                    $plugin = $p->init($plugins);
                    if ($plugin->database_fields) {
                        $this->load->dbforge();
                        foreach ($plugin->database_fields as $table => $fields) {
                            $table = $db_config['prefix'] . $table;
                            foreach ($fields as $column => $info) {
                                $this->dbforge->drop_column($table, $column);
                            }
                        }

                        $this->_clear_datamapper_cache();
                    }

                    $p->delete();
                }

                $this->_compile_plugins();
                exit;
                break;

            case 'post':
                // Only a plugin folder in storage/plugins, never one of Koken's own handler plugins
                $installable = false;
                foreach ($plugins as $plugin) {
                    if (isset($_POST['path']) && $plugin['path'] === $_POST['path'] && empty($plugin['internal'])) {
                        $installable = true;
                    }
                }
                if (!$installable) {
                    $this->error('404', 'Plugin not found.');
                    return;
                }

                $p = new Plugin();
                $p->path = $_POST['path'];
                $p->setup = $p->run_plugin_method('require_setup', $plugins) === false;

                if ($p->save()) {
                    $plugin = $p->init($plugins);
                    if ($plugin->database_fields) {
                        $this->load->dbforge();
                        foreach ($plugin->database_fields as $table => $fields) {
                            $table = $db_config['prefix'] . $table;
                            foreach ($fields as $column => $info) {
                                $this->dbforge->add_column($table, array( $column => $info ));
                            }
                        }

                        $this->_clear_datamapper_cache();
                    }
                    $p->run_plugin_method('after_install', $plugins);
                }

                $this->_compile_plugins();

                $this->redirect('/plugins');
                break;

            case 'put':
                unset($_POST['_method']);
                $data = serialize($_POST);
                $p = new Plugin();
                $p->where('id', $id)->get();
                $p->save_data($plugins, $_POST);

                $validate = $p->run_plugin_method('confirm_setup', $plugins, $data);

                if ($validate === true) {
                    $p->setup = 1;
                    $p->save();

                    $this->_compile_plugins();
                    exit;
                } else {
                    $this->error(400, $validate);
                    return;
                }
                break;

            default:
                $data = array( 'plugins' => $plugins );

                function sortByName($a, $b)
                {
                    return intval($a['name'] > $b['name']);
                }

                usort($data['plugins'], 'sortByName');

                $data['plugins'] = Shutter::filter('api.plugins', array($data['plugins']));
                $data['custom_sources'] = Shutter::$custom_sources;

                $this->set_response_data($data);
                break;
        }
    }
}

/* End of file system.php */
/* Location: ./system/application/controllers/plugins.php */
