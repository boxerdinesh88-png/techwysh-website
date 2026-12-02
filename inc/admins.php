<?php
// Admin users and their access. The owner (created on first setup, kept in data/config.json) can do everything,
// including managing users. Added users (data/admins.json) only see the sections the owner ticked for them.
require_once __DIR__ . '/store.php';

/** Sections an added user can be given. */
function admin_sections()
{
    return array('applications' => 'Applications (resumes)', 'messages' => 'Contact messages', 'jobs' => 'Job posts',
                 'blog' => 'Blog posts', 'employees' => 'Employees (master forms)');
}

/** The owner as a user record, built from data/config.json. */
function admin_owner($config)
{
    return array('id' => 'owner', 'user' => $config['user'], 'name' => $config['user'], 'hash' => $config['hash'],
                 'perms' => array_keys(admin_sections()), 'owner' => true, 'active' => true);
}

function admin_find($id, $config)
{
    if ($id === 'owner') return !empty($config['hash']) ? admin_owner($config) : null;
    foreach (store('admins') as $u) if ($u['id'] === $id) return $u;
    return null;
}

/** Owner or added user whose username matches (any capital letters) and password is right; null otherwise. */
function admin_check_login($config, $username, $password)
{
    $username = strtolower($username);
    $candidates = !empty($config['hash']) ? array(admin_owner($config)) : array();
    foreach (store('admins') as $u) $candidates[] = $u;
    foreach ($candidates as $u) {
        if (!empty($u['active']) && hash_equals(strtolower($u['user']), $username) && password_verify($password, $u['hash'])) return $u;
    }
    return null;
}

function admin_can($me, $section) { return !empty($me['owner']) || in_array($section, $me['perms'], true); }

/** Section an action or download belongs to ('' = any signed-in user, 'owner' = owner only). */
function admin_action_section($action)
{
    $map = array('app_' => 'applications', 'msg_' => 'messages', 'job_' => 'jobs', 'post_' => 'blog', 'emp_' => 'employees', 'user_' => 'owner');
    foreach ($map as $prefix => $section) if (strpos($action, $prefix) === 0) return $section;
    return '';
}

function admin_username_taken($config, $username, $except_id = '')
{
    if (strtolower($config['user']) === strtolower($username)) return true;
    foreach (store('admins') as $u) if ($u['id'] !== $except_id && strtolower($u['user']) === strtolower($username)) return true;
    return false;
}

/** Ticked sections from the form, keeping only real ones. */
function admin_perms_from_post()
{
    $p = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : array();
    return array_values(array_intersect(array_keys(admin_sections()), $p));
}
