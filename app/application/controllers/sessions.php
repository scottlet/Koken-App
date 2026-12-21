<?php

class Sessions extends Koken_Controller
{
    public function __construct()
    {
        $this->caching = false;
        $this->purges_cache = false;
        $this->auto_authenticate = false;
        parent::__construct();
    }

    public function index()
    {
        if ($this->method == 'get') {
            $auth = $this->authenticate();
            // Admin sessions expire after 14 days: collect them when an admin session asks, and
            // treat the caller's own session as gone if it was one of them
            if ($auth && $auth[2] === 'god') {
                $this->_gc_sessions();
                $own = new Application();
                if (!$own->where('token', $auth[1])->count()) {
                    $auth = false;
                }
            }
            // A caller with no user (the site key, a user-less token) has no session
            if ($auth && !empty($auth[0])) {
                $user_id = $auth[0];
                $u = new User();
                $u->get_by_id($user_id);
                if ($u->exists()) {
                    $this->set_response_data(array(
                        'token' => $auth[1],
                        'user' => $u->to_array()
                    ));
                } else {
                    $this->error('404', 'User not found.');
                    return;
                }
            } else {
                $this->error('404', 'Session not found.');
                return;
            }
        } else {
            switch ($this->method) {
                case 'post':
                    $u = new User();
                    if ($this->input->post('email') && $this->input->post('password')) {
                        $u->where('email', $this->input->post('email'))
                            ->limit(1)
                            ->get();

                        if ($u->exists() && $u->check_password($this->input->post('password'))) {
                            // GC old sessions on a successful sign-in
                            $this->_gc_sessions();

                            $u->create_session($this->session, $this->input->post('remember') === 'on');
                        } else {
                            $this->error('404', 'User not found.');
                            return;
                        }
                    } else {
                        $this->error('403', 'Required parameters "email" and/or "password" are not present.');
                        return;
                    }
                    $this->redirect("/sessions");
                    break;
                case 'delete':
                    $auth = $this->authenticate();
                    if (!$auth || empty($auth[0])) {
                        $this->error('401', 'Not authorized to perform this action.');
                        return;
                    }
                    $a = new Application();
                    $a->where('token', $auth[1])->get();
                    $a->delete();

                    $user_id = $auth[0];
                    $u = new User();
                    $u->get_by_id($user_id);
                    $u->remember_me = null;
                    $u->save();

                    $this->load->helper('cookie');
                    delete_cookie('remember_me');

                    $this->session->sess_destroy();
                    exit;
                    break;
            }
        }
    }
}

/* End of file sessions.php */
/* Location: ./system/application/controllers/sessions.php */
