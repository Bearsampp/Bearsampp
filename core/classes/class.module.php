<?php
/*
 * Copyright (c) 2021-2026 Bearsampp
 * License:  GNU General Public License version 3 or later; see LICENSE.txt
 * Author: Bear
 * Website: https://bearsampp.com
 * Github: https://github.com/Bearsampp
 */

/**
 * Abstract class representing a module in the Bearsampp application.
 * This class provides common functionalities for managing modules such as apps, bins, and tools.
 */
abstract class Module
{
    /** @var array In-memory parsed configuration cache keyed by md5 of the conf path. */
    private static $configCache = array();

    /** @var string The module type (app, bin or tool). */
    private $type;

    /** @var string The module ID (the folder name of the module). */
    private $id;

    /** @var string The module name. */
    protected $name;

    /** @var string The module version. */
    protected $version;

    /** @var string The module release, defaults to 'N/A'. */
    protected $release = 'N/A';

    /** @var string The root path containing the module's versions. */
    public $rootPath;

    /** @var string The path to the current (selected) version. */
    public $currentPath;

    /** @var string The path to the 'current' symlink. */
    public $symlinkPath;

    /** @var bool Whether the module is enabled (its current version exists). */
    protected $enable;

    /** @var string The path to the module's bearsampp.conf file. */
    protected $bearsamppConf;

    /** @var array The parsed contents of bearsampp.conf. */
    protected $bearsamppConfRaw;

    /**
     * Constructor for the Module class.
     * Initializes the module with default values.
     */
    protected function __construct()
    {
        // Initialization logic can be added here if needed
    }

    /**
     * Reloads the module configuration based on the provided ID and type.
     *
     * @param   string|null  $id    The ID of the module. If null, the current ID is used.
     * @param   string|null  $type  The type of the module. If null, the current type is used.
     */
    protected function reload($id = null, $type = null)
    {
        global $bearsamppRoot;

        $this->id   = empty($id) ? $this->id : $id;
        $this->type = empty($type) ? $this->type : $type;
        $mainPath   = 'N/A';

        switch ($this->type) {
            case Apps::TYPE:
                $mainPath = Path::getAppsPath();
                break;
            case Bins::TYPE:
                $mainPath = Path::getBinPath();
                break;
            case Tools::TYPE:
                $mainPath = Path::getToolsPath();
                break;
        }

        $this->rootPath      = $mainPath . '/' . $this->id;
        $this->currentPath   = $this->rootPath . '/' . $this->id . $this->version;
        $this->symlinkPath   = $this->rootPath . '/current';
        $this->enable        = is_dir($this->currentPath);
        $this->bearsamppConf = $this->currentPath . '/bearsampp.conf';

        $cacheKey = md5($this->bearsamppConf);
        if (!isset(self::$configCache[$cacheKey])) {
            // CacheManager handles both disk cache and parsing
            $data = CacheManager::load(
                $this->bearsamppConf,
                function ($path) {
                    return @parse_ini_file($path) ?: [];
                },
                $cacheKey
            );

            if (!empty($data)) {
                $this->bearsamppConfRaw       = $data;
                self::$configCache[$cacheKey] = $this->bearsamppConfRaw;
            } else {
                $this->bearsamppConfRaw = [];
                // Do not cache empty results in memory to allow retry on next reload
            }
        } else {
            $this->bearsamppConfRaw = self::$configCache[$cacheKey];
        }

        if (!Symlinks::isSkippingSymlinkCreation()) {
            Symlinks::createModuleSymlink($this);
        }
    }


    /**
     * Replaces a specific key-value pair in the configuration file.
     *
     * @param   string  $key    The key to replace.
     * @param   string  $value  The new value for the key.
     */
    protected function replace($key, $value)
    {
        $this->replaceAll(array($key => $value));
    }

    /**
     * Replaces multiple key-value pairs in the configuration file.
     *
     * @param   array  $params  An associative array of key-value pairs to replace.
     *
     * @throws RuntimeException If the configuration key or value is invalid.
     */
    protected function replaceAll($params)
    {
        $content = file_get_contents($this->bearsamppConf);

        foreach ($params as $key => $value) {
            // Same hardening as Config::replaceAll() - the key is used in a
            // regex pattern and the value in the INI content, so both must be
            // validated to prevent config poisoning.
            if (!is_string($key) || preg_match('/^[a-zA-Z0-9_-]+$/', $key) !== 1) {
                throw new RuntimeException('Invalid configuration key: ' . var_export($key, true));
            }
            $value = (string)$value;
            if (preg_match('/[\r\n"\x00-\x1F\x7F]/', $value) === 1) {
                throw new RuntimeException('Invalid configuration value for key: ' . $key);
            }

            $content                      = preg_replace('|' . preg_quote($key, '|') . ' = .*|', $key . ' = ' . '"' . $value . '"', $content);
            $this->bearsamppConfRaw[$key] = $value;
        }

        file_put_contents($this->bearsamppConf, $content);

        // Invalidate both memory cache and disk cache
        self::invalidateConfigCacheForPath($this->bearsamppConf);
    }

    /**
     * Invalidates the configuration cache for a given source path.
     * Clears both in-memory cache and disk cache via CacheManager.
     *
     * @param   string  $sourcePath  The path to the configuration file to invalidate cache for.
     */
    public static function invalidateConfigCacheForPath($sourcePath)
    {
        $cacheKey = md5($sourcePath);
        unset(self::$configCache[$cacheKey]);
        CacheManager::invalidate($sourcePath);
    }

    /**
     * Clears all in-memory configuration caches.
     */
    public static function clearMemoryCache()
    {
        self::$configCache = array();
    }

    /**
     * Updates the module configuration.
     *
     * @param   int   $sub         The sub-level for logging indentation.
     * @param   bool  $showWindow  Whether to show a window during the update process.
     */
    public function update($sub = 0, $showWindow = false)
    {
        $this->updateConfig(null, $sub, $showWindow);
    }

    /**
     * Updates the module configuration with a specific version.
     *
     * @param   string|null  $version     The version to update to. If null, the current version is used.
     * @param   int          $sub         The sub-level for logging indentation.
     * @param   bool         $showWindow  Whether to show a window during the update process.
     */
    protected function updateConfig($version = null, $sub = 0, $showWindow = false)
    {
        $version = $version == null ? $this->version : $version;
        Log::debug(($sub > 0 ? str_repeat(' ', 2 * $sub) : '') . 'Update ' . $this->name . ' ' . $version . ' config');
    }

    /**
     * Returns the name of the module.
     *
     * @return string The name of the module.
     */
    public function __toString()
    {
        return $this->getName();
    }

    /**
     * Gets the type of the module.
     *
     * @return string The type of the module.
     */
    public function getType()
    {
        return $this->type;
    }

    /**
     * Gets the ID of the module.
     *
     * @return string The ID of the module.
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Gets the name of the module.
     *
     * @return string The name of the module.
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * Gets the version of the module.
     *
     * @return string The version of the module.
     */
    public function getVersion()
    {
        return $this->version;
    }

    /**
     * Gets the list of available versions for the module.
     *
     * @return array The list of available versions.
     */
    public function getVersionList()
    {
        return Filesystem::getVersionList($this->rootPath);
    }

    /**
     * Sets the version of the module.
     *
     * @param   string  $version  The version to set.
     */
    abstract public function setVersion($version);

    /**
     * Gets the release information of the module.
     *
     * @return string The release information.
     */
    public function getRelease()
    {
        return $this->release;
    }


    /**
     * Checks if the module is enabled.
     *
     * @return bool True if the module is enabled, false otherwise.
     */
    public function isEnable()
    {
        return $this->enable;
    }

    /**
     * Checks if the module's binaries are present on disk.
     *
     * isEnable() cannot answer this on its own: each bin folds the configured
     * enable flag into $this->enable after the constructor has already used it
     * to mean "the versioned directory exists". The two states are operationally
     * different — a bin that was never downloaded needs installing, whereas one
     * that is installed but switched off needs nothing at all — so anything
     * reporting on the state of the stack needs them separately.
     *
     * @return bool True if the module's version directory exists, false otherwise.
     */
    public function isInstalled()
    {
        return is_dir($this->currentPath);
    }

    /**
     * Creates a temporary MySQL/MariaDB client option file holding connection
     * credentials so they never appear in a generated .bat script, process
     * command line or log file.
     *
     * The file is meant to be passed as the first option via
     * --defaults-extra-file= and deleted by the caller immediately after the
     * command completes. Values are rejected if they could break out of the
     * option-file line syntax, and backslashes are doubled because MySQL option
     * files interpret backslash escapes.
     *
     * @param   string  $user      The client user name.
     * @param   string  $password  The client password.
     * @param   string  $prefix    A short identifier for the temporary file name.
     *
     * @return string|false The absolute option file path, or false on failure.
     */
    protected function createClientDefaultsFile($user, $password, $prefix)
    {
        $user     = (string)$user;
        $password = (string)$password;

        // A value is always written after "user=" or "password=" on its own
        // line, so only line/control characters could break out of the option
        // file syntax. Config::replaceAll() already forbids these; this is
        // defense in depth for direct callers too.
        if (preg_match('/[\x00-\x1F\x7F]/', $user . $password) === 1) {
            return false;
        }

        $tmpDir = Path::getTmpPath();
        if (!is_string($tmpDir) || $tmpDir === '' || !is_dir($tmpDir)) {
            return false;
        }

        $path    = $tmpDir . '/bearsampp-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) . '-' . bin2hex(random_bytes(8)) . '.cnf';
        $escape  = static function ($value) {
            $value = str_replace('\\', '\\\\', $value);
            $value = str_replace('"', '\\"', $value);
            return '"' . $value . '"';
        };
        $content = '[client]' . PHP_EOL;
        if ($user !== '') {
            $content .= 'user=' . $escape($user) . PHP_EOL;
        }
        if ($password !== '') {
            $content .= 'password=' . $escape($password) . PHP_EOL;
        }

        if (file_put_contents($path, $content, LOCK_EX) === false) {
            return false;
        }
        @chmod($path, 0600);

        return $path;
    }

    /**
     * Removes a temporary client option file created by createClientDefaultsFile().
     *
     * @param   string|null  $path  The option file path.
     *
     * @return void
     */
    protected function deleteClientDefaultsFile($path)
    {
        if (is_string($path) && $path !== '') {
            @unlink($path);
        }
    }
}
