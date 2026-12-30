<?php
require_once "Models/User.php";

class AuthManager
{
    private $user;

    public function __construct()
    {
        if (!isset($_SESSION)) {
            session_start();
        }
        $this->user = new User();
    }

    public function login($identifier, $password)
    {
        $user = $this->user;
        return $user->login($identifier, $password);
    }

    public function register($name, $email, $password)
    {
        $user = $this->user;
        return $user->register($name, $email, $password);
    }

    public static function logout()
    {
        session_destroy();
        self::clearUser();
    }

    public static function isLoggedIn($model = null)
    {
        return self::getUser($model) !== null;
    }

    public static function getUser($model = null)
    {
        $id = filter_var($_COOKIE['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || (int) ($_SESSION['auth_user_id'] ?? 0) !== $id || !isset($_COOKIE['user_name']) || $_COOKIE['user_name'] === '') {
            return null;
        }

        $user = ($model ?? new User())->getUserById($id);
        if (!$user || !$user['active'] || $user['username'] !== $_COOKIE['user_name']) {
            self::clearUser();
            return null;
        }

        return [
            'id' => $user['ID'],
            'email' => $user['email'],
            'name' => $user['username'],
            'group_ID' => $user['group_ID']
        ];
    }

    private static function getCookieExpireTime()
    {
        return time() + 60 * 60 * 24 * 30; // 30 days
    }

    public static function setUser($id, $email, $name)
    {
        session_regenerate_id(true);
        $_SESSION['auth_user_id'] = (int) $id;
        setcookie('user_id', $id, AuthManager::getCookieExpireTime(), '/');
        setcookie('user_email', $email ?? '', AuthManager::getCookieExpireTime(), '/');
        setcookie('user_name', $name, AuthManager::getCookieExpireTime(), '/');
    }

    public static function clearUser()
    {
        unset($_SESSION['auth_user_id']);
        unset($_COOKIE['user_id'], $_COOKIE['user_email'], $_COOKIE['user_name']);
        setcookie('user_id', '', time() - 3600, '/');
        setcookie('user_email', '', time() - 3600, '/');
        setcookie('user_name', '', time() - 3600, '/');
    }

    public static function checkLogin()
    {
        $user = self::getUser();
        if (!$user) {
            header('Location: /auth/login');
            exit();
        }
        return $user;
    }
}
