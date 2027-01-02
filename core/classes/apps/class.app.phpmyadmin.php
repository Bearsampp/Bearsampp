<?php
/*
 * Copyright (c) 2021-2026 Bearsampp
 * License:  GNU General Public License version 3 or later; see LICENSE.txt
 * Author: Bear
 * Website: https://bearsampp.com
 * Github: https://github.com/Bearsampp
 */

/**
 * Class AppPhpmyadmin
 *
 * This class represents the phpMyAdmin application module in the Bearsampp application.
 * It extends the Module class and provides functionalities specific to phpMyAdmin,
 * such as configuration management and version handling.
 */
class AppPhpmyadmin extends Module
{
    /**
     * Constant for the configuration key representing the phpMyAdmin version.
     */
    const ROOT_CFG_VERSION = 'phpmyadminVersion';

    /**
     * Constant for the configuration key representing the phpMyAdmin configuration file.
     */
    const LOCAL_CFG_CONF = 'phpmyadminConf';

    /**
     * @var string The path to the phpMyAdmin configuration file.
     */
    private $conf;

    /**
     * Constructor for the AppPhpmyadmin class.
     *
     * @param   string  $id    The ID of the module.
     * @param   string  $type  The type of the module.
     */
    public function __construct($id, $type)
    {
        Log::initClass($this);
        $this->reload($id, $type);
    }

    /**
     * Reloads the module configuration based on the provided ID and type.
     *
     * @param   string|null  $id    The ID of the module. If null, the current ID is used.
     * @param   string|null  $type  The type of the module. If null, the current type is used.
     */
    public function reload($id = null, $type = null)
    {
        global $bearsamppConfig, $bearsamppLang;
        Log::reloadClass($this);

        // This makes name and version the values in bearsampp.conf
        $this->name    = $bearsamppLang->getValue(Lang::PHPMYADMIN);
        $this->version = $bearsamppConfig->getRaw(self::ROOT_CFG_VERSION);
        parent::reload($id, $type);

        if (!empty($this->bearsamppConfRaw)) {
            $this->conf = $this->symlinkPath . '/' . $this->bearsamppConfRaw[self::LOCAL_CFG_CONF];
        }

        if (!$this->enable) {
            Log::info($this->name . ' is not enabled!');

            return;
        }
        if (!is_dir($this->currentPath)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_FILE_NOT_FOUND), $this->name . ' ' . $this->version, $this->currentPath));
        }
        if (!is_dir($this->symlinkPath)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_FILE_NOT_FOUND), $this->name . ' ' . $this->version, $this->symlinkPath));

            return;
        }
        if (!is_file($this->bearsamppConf)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_CONF_NOT_FOUND), $this->name . ' ' . $this->version, $this->bearsamppConf));
        }
        if (!is_file($this->conf)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_CONF_NOT_FOUND), $this->name . ' ' . $this->version, $this->conf));
        }
    }

    /**
     * Updates the configuration of the phpMyAdmin module.
     *
     * @param   string|null  $version     The version to update to. If null, the current version is used.
     * @param   int          $sub         The sub-level for logging indentation.
     * @param   bool         $showWindow  Whether to show a window during the update process.
     *
     * @return bool True if the update was successful, false otherwise.
     */
    protected function updateConfig($version = null, $sub = 0, $showWindow = false)
    {
        global $bearsamppRoot, $bearsamppBins;

        if (!$this->enable) {
            return true;
        }

        $version = $version == null ? $this->version : $version;
        Log::debug(($sub > 0 ? str_repeat(' ', 2 * $sub) : '') . 'Update ' . $this->name . ' ' . $version . ' config');

        $alias = Path::getAliasPath() . '/phpmyadmin.conf';
        if (is_file($alias)) {
            Util::replaceInFile($alias, array(
                '/^Alias\s\/phpmyadmin\s.*/' => 'Alias /phpmyadmin "' . Path::getModuleSymlinkPath($this) . '/"',
                '/^<Directory\s.*/'          => '<Directory "' . Path::getModuleSymlinkPath($this) . '/">',
            ));
        } else {
            Log::error($this->getName() . ' alias not found : ' . $alias);
        }

        if ($bearsamppBins->getMysql()->isEnable()) {
            Util::replaceInFile($this->getConf(), array(
                '/^\$mysqlPort\s=\s(\d+)/' => '$mysqlPort = ' . $bearsamppBins->getMysql()->getPort() . ';',
                '/^\$mysqlRootUser\s=\s/'  => '$mysqlRootUser = ' . var_export($bearsamppBins->getMysql()->getRootUser(), true) . ';',
                '/^\$mysqlRootPwd\s=\s/'   => '$mysqlRootPwd = ' . var_export($bearsamppBins->getMysql()->getRootPwd(), true) . ';'
            ));
        }
        if ($bearsamppBins->getMariadb()->isEnable()) {
            Util::replaceInFile($this->getConf(), array(
                '/^\$mariadbPort\s=\s(\d+)/' => '$mariadbPort = ' . $bearsamppBins->getMariadb()->getPort() . ';',
                '/^\$mariadbRootUser\s=\s/'  => '$mariadbRootUser = ' . var_export($bearsamppBins->getMariadb()->getRootUser(), true) . ';',
                '/^\$mariadbRootPwd\s=\s/'   => '$mariadbRootPwd = ' . var_export($bearsamppBins->getMariadb()->getRootPwd(), true) . ';'
            ));
        }

        return true;
    }

    /**
     * Sets the version of the phpMyAdmin module.
     *
     * @param   string  $version  The version to set.
     */
    public function setVersion($version)
    {
        global $bearsamppConfig;
        $this->version = $version;
        $bearsamppConfig->replace(self::ROOT_CFG_VERSION, $version);
        $this->reload();
    }

    /**
     * Gets the path to the phpMyAdmin configuration file.
     *
     * @return string The path to the configuration file.
     */
    public function getConf()
    {
        return $this->conf;
    }
}
