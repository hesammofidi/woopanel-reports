<?php

declare(strict_types=1);

namespace WooPanel;

use WP_User;
use WP_User_Query;

final class Users
{
    private const MARKER = '_woopanel_managed_user';
    private const ROLES = ['customer' => 'مشتری', Access::STORE => 'فروشنده فروشگاه', Access::INSTAGRAM => 'ادمین اینستاگرام'];

    public static function screen(array $query): array
    {
        global $wpdb;
        $page = max(1, (int) Hub::field($query, 'page', '1'));
        $search = mb_substr(Hub::field($query, 'q'), 0, 100);
        $filters = ['relation' => 'OR', ['key' => self::MARKER, 'value' => '1']];
        foreach (array_keys(self::ROLES) as $role) {
            $filters[] = ['key' => $wpdb->get_blog_prefix() . 'capabilities', 'value' => '"' . $role . '"', 'compare' => 'LIKE'];
        }
        $args = ['number' => 25, 'paged' => $page, 'orderby' => 'login', 'meta_query' => $filters];
        if ($search !== '') {
            $args += ['search' => '*' . $search . '*', 'search_columns' => ['user_login', 'user_email', 'display_name']];
        }
        $result = new WP_User_Query($args);
        $users = array_values(array_filter($result->get_results(), self::editable(...)));
        $totalPages = max(1, (int) ceil($result->get_total() / 25));
        $editId = (int) Hub::field($query, 'user', '0');
        $edit = $editId > 0 ? get_user_by('id', $editId) : false;
        if ($editId > 0 && (!$edit || !self::editable($edit))) {
            wp_die('ویرایش این کاربر از WooPanel مجاز نیست.', '', ['response' => 403]);
        }
        $roleOptions = self::ROLES;

        return compact('users', 'page', 'totalPages', 'search', 'edit', 'roleOptions');
    }

    public static function save(array $input): void
    {
        if (!Access::manager()) {
            wp_die('شما اجازهٔ مدیریت کاربران را ندارید.', '', ['response' => 403]);
        }
        $id = (int) Hub::field($input, 'user', '0');
        $role = Hub::field($input, 'role');
        $existing = $id > 0 ? get_user_by('id', $id) : false;
        if ($id > 0 && (!$existing || !self::editable($existing))) {
            wp_die('ویرایش این کاربر از WooPanel مجاز نیست.', '', ['response' => 403]);
        }
        if (!isset(self::ROLES[$role]) && !($existing && $role === '')) {
            throw new \InvalidArgumentException('نقش انتخاب‌شده مجاز نیست.');
        }
        $email = Hub::field($input, 'email');
        if (!is_email($email)) {
            throw new \InvalidArgumentException('ایمیل معتبر وارد کنید.');
        }
        $password = is_string($input['password'] ?? null) ? wp_unslash($input['password']) : '';
        if ((!$existing || $password !== '') && (strlen($password) < 12 || strlen($password) > 72)) {
            throw new \InvalidArgumentException('رمز باید بین ۱۲ تا ۷۲ بایت باشد.');
        }
        $name = sanitize_text_field(Hub::field($input, 'name'));
        $values = ['user_email' => $email, 'display_name' => $name];
        if ($password !== '') {
            $values['user_pass'] = $password;
        }
        if ($existing) {
            $result = wp_update_user($values + ['ID' => $existing->ID]);
        } else {
            $username = Hub::field($input, 'username');
            if ($username === '' || !validate_username($username)) {
                throw new \InvalidArgumentException('نام کاربری معتبر وارد کنید.');
            }
            $result = wp_insert_user($values + ['user_login' => $username, 'role' => $role]);
        }
        if (is_wp_error($result)) {
            throw new \InvalidArgumentException(wp_strip_all_tags($result->get_error_message()));
        }
        $user = get_user_by('id', $result);
        if (!$user || !self::editable($user)) {
            wp_die('تغییر نقش این کاربر از WooPanel مجاز نیست.', '', ['response' => 403]);
        }
        if ($existing) {
            $user->set_role($role);
        }
        update_user_meta($result, self::MARKER, '1');
    }

    private static function editable(WP_User $user): bool
    {
        if ($user->ID === get_current_user_id() || Access::administrator($user)) {
            return false;
        }
        if ($user->roles === []) {
            return get_user_meta($user->ID, self::MARKER, true) === '1';
        }
        foreach ($user->caps as $cap => $enabled) {
            if ($enabled && !isset(self::ROLES[$cap])) {
                return false;
            }
        }

        return array_diff($user->roles, array_keys(self::ROLES)) === [];
    }
}
