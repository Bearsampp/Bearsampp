<?php
/*
 * Copyright (c) 2021-2026 Bearsampp
 * License:  GNU General Public License version 3 or later; see LICENSE.txt
 * Author: Bear
 * Website: https://bearsampp.com
 * Github: https://github.com/Bearsampp
 */

/**
 * Class BinMariadb
 *
 * This class represents the MariaDB module in the Bearsampp application.
 * It handles the configuration, management, and operations related to MariaDB.
 */
class BinMariadb extends Module
{
    /**
     * The name of the Windows service.
     */
    const SERVICE_NAME = 'bearsamppmariadb';

    /**
     * Configuration key for the MariaDB enable flag in the root configuration.
     */
    const ROOT_CFG_ENABLE = 'mariadbEnable';
    /**
     * Configuration key for the MariaDB version in the root configuration.
     */
    const ROOT_CFG_VERSION = 'mariadbVersion';

    /**
     * Configuration key for the MariaDB executable in the local configuration.
     */
    const LOCAL_CFG_EXE = 'mariadbExe';
    /**
     * Configuration key for the MariaDB CLI executable in the local configuration.
     */
    const LOCAL_CFG_CLI_EXE = 'mariadbCliExe';
    /**
     * Configuration key for the MariaDB admin executable in the local configuration.
     */
    const LOCAL_CFG_ADMIN = 'mariadbAdmin';
    /**
     * Configuration key for the MariaDB configuration file in the local configuration.
     */
    const LOCAL_CFG_CONF = 'mariadbConf';
    /**
     * Configuration key for the MariaDB port in the local configuration.
     */
    const LOCAL_CFG_PORT = 'mariadbPort';
    /**
     * Configuration key for the MariaDB root user in the local configuration.
     */
    const LOCAL_CFG_ROOT_USER = 'mariadbRootUser';
    /**
     * Configuration key for the MariaDB root password in the local configuration.
     */
    const LOCAL_CFG_ROOT_PWD = 'mariadbRootPwd';

    /**
     * Command line option to display the MariaDB version.
     */
    const CMD_VERSION = '--version';
    /**
     * Command line option to display MariaDB server variables.
     */
    const CMD_VARIABLES = 'variables';
    /**
     * Command line option to perform a syntax check on the configuration.
     */
    const CMD_SYNTAX_CHECK = '--help --verbose 1>NUL';

    /**
     * @var Win32Service The Windows service instance.
     */
    private $service;
    /**
     * @var string The path to the MariaDB error log file.
     */
    private $errorLog;

    /**
     * @var string The path to the MariaDB executable.
     */
    private $exe;
    /**
     * @var string The path to the MariaDB configuration file.
     */
    private $conf;
    /**
     * @var string The port number of the MariaDB server.
     */
    private $port;
    /**
     * @var string The root user name of the MariaDB server.
     */
    private $rootUser;
    /**
     * @var string The root password of the MariaDB server.
     */
    private $rootPwd;
    /**
     * @var string The path to the MariaDB CLI executable.
     */
    private $cliExe;
    /**
     * @var string The path to the MariaDB admin executable.
     */
    private $admin;

    /**
     * Constructs a BinMariadb object and initializes the module.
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
        global $bearsamppRoot, $bearsamppConfig, $bearsamppLang;
        Log::reloadClass($this);

        $this->name    = $bearsamppLang->getValue(Lang::MARIADB);
        $this->version = $bearsamppConfig->getRaw(self::ROOT_CFG_VERSION);
        parent::reload($id, $type);

        $this->enable   = $this->enable && $bearsamppConfig->getRaw(self::ROOT_CFG_ENABLE);
        $this->service  = new Win32Service(self::SERVICE_NAME);
        $this->errorLog = Path::getLogsPath() . '/mariadb.log';

        if (!empty($this->bearsamppConfRaw)) {
            $this->exe      = $this->symlinkPath . '/' . $this->bearsamppConfRaw[self::LOCAL_CFG_EXE];
            $this->conf     = $this->symlinkPath . '/' . $this->bearsamppConfRaw[self::LOCAL_CFG_CONF];
            $this->port     = $this->bearsamppConfRaw[self::LOCAL_CFG_PORT];
            $this->rootUser = isset($this->bearsamppConfRaw[self::LOCAL_CFG_ROOT_USER]) ? $this->bearsamppConfRaw[self::LOCAL_CFG_ROOT_USER] : 'root';
            $this->rootPwd  = isset($this->bearsamppConfRaw[self::LOCAL_CFG_ROOT_PWD]) ? $this->bearsamppConfRaw[self::LOCAL_CFG_ROOT_PWD] : '';
            $this->cliExe   = $this->symlinkPath . '/' . $this->bearsamppConfRaw[self::LOCAL_CFG_CLI_EXE];
            $this->admin    = $this->symlinkPath . '/' . $this->bearsamppConfRaw[self::LOCAL_CFG_ADMIN];
        }

        if (!$this->enable) {
            Log::info($this->name . ' is not enabled!');

            return;
        }
        if (!is_dir($this->currentPath)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_FILE_NOT_FOUND), $this->name . ' ' . $this->version, $this->currentPath));

            return;
        }
        if (!is_dir($this->symlinkPath)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_FILE_NOT_FOUND), $this->name . ' ' . $this->version, $this->symlinkPath));

            return;
        }
        if (!is_file($this->bearsamppConf)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_CONF_NOT_FOUND), $this->name . ' ' . $this->version, $this->bearsamppConf));

            return;
        }
        if (!is_file($this->exe)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_EXE_NOT_FOUND), $this->name . ' ' . $this->version, $this->exe));

            return;
        }
        if (!is_file($this->conf)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_CONF_NOT_FOUND), $this->name . ' ' . $this->version, $this->conf));

            return;
        }
        if (!is_numeric($this->port) || $this->port <= 0) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_INVALID_PARAMETER), self::LOCAL_CFG_PORT, $this->port));

            return;
        }
        if (empty($this->rootUser)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_INVALID_PARAMETER), self::LOCAL_CFG_ROOT_USER, $this->rootUser));

            return;
        }
        if (!is_file($this->cliExe)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_EXE_NOT_FOUND), $this->name . ' ' . $this->version, $this->cliExe));

            return;
        }
        if (!is_file($this->admin)) {
            Log::error(sprintf($bearsamppLang->getValue(Lang::ERROR_EXE_NOT_FOUND), $this->name . ' ' . $this->version, $this->admin));

            return;
        }

        $this->service->setDisplayName(APP_TITLE . ' ' . $this->getName());
        $this->service->setBinPath($this->exe);
        $this->service->setParams('--defaults-file="' . Path::formatWindowsPath($this->conf) . '" ' . self::SERVICE_NAME);
        $this->service->setStartType(Win32Service::SERVICE_DEMAND_START);
        $this->service->setErrorControl(Win32Service::SERVER_ERROR_NORMAL);
    }

    /**
     * Replaces multiple key-value pairs in the configuration file.
     *
     * @param   array  $params  An associative array of key-value pairs to replace.
     */
    protected function replaceAll($params)
    {
        $content = file_get_contents($this->bearsamppConf);

        foreach ($params as $key => $value) {
            $content                      = preg_replace('|' . $key . ' = .*|', $key . ' = ' . '"' . $value . '"', $content);
            $this->bearsamppConfRaw[$key] = $value;
            switch ($key) {
                case self::LOCAL_CFG_PORT:
                    $this->port = $value;
                    break;
                case self::LOCAL_CFG_ROOT_USER:
                    $this->rootUser = $value;
                    break;
                case self::LOCAL_CFG_ROOT_PWD:
                    $this->rootPwd = $value;
                    break;
            }
        }

        file_put_contents($this->bearsamppConf, $content);

        self::invalidateConfigCacheForPath($this->bearsamppConf);
    }

    /**
     * Changes the port for MariaDB.
     *
     * @param   int    $port           The new port number.
     * @param   bool   $checkUsed      Whether to check if the port is already in use.
     * @param   mixed  $wbProgressBar  The progress bar object for UI updates.
     *
     * @return bool|string True if the port was changed successfully, or the process using the port if it is in use.
     */
    public function changePort($port, $checkUsed = false, $wbProgressBar = null)
    {
        global $bearsamppWinbinder;

        if (!Validator::isValidPort($port)) {
            Log::error($this->getName() . ' port not valid: ' . $port);

            return false;
        }

        $port = intval($port);
        $bearsamppWinbinder->incrProgressBar($wbProgressBar);

        $isPortInUse = ServiceHelper::isPortInUse($port);
        if (!$checkUsed || $isPortInUse === false) {
            // bearsampp.conf
            $this->setPort($port);
            $bearsamppWinbinder->incrProgressBar($wbProgressBar);

            // conf
            $this->update();
            $bearsamppWinbinder->incrProgressBar($wbProgressBar);

            return true;
        }

        Log::debug($this->getName() . ' port in used: ' . $port . ' - ' . $isPortInUse);

        return $isPortInUse;
    }

    /**
     * Checks if the specified port is used by MariaDB.
     *
     * @param   int   $port        The port number to check.
     * @param   bool  $showWindow  Whether to show a window with the result.
     *
     * @return bool True if the port is used by MariaDB, false otherwise.
     */
    public function checkPort($port, $showWindow = false)
    {
        global $bearsamppLang, $bearsamppWinbinder;
        $boxTitle = sprintf($bearsamppLang->getValue(Lang::CHECK_PORT_TITLE), $this->getName(), $port);

        if (!Validator::isValidPort($port)) {
            Log::error($this->getName() . ' port not valid: ' . $port);

            return false;
        }

        $fp = @fsockopen(APP_LOCALHOST, $port, $errno, $errstr, 5);
        if ($fp) {
            // Reset mysqli to non-exception mode so connect/query failures
            // return false instead of throwing an uncaught mysqli_sql_exception
            // that would freeze the WinBinder GUI thread.
            mysqli_report(MYSQLI_REPORT_OFF);

            $dbLink    = mysqli_connect(APP_LOCALHOST . ':' . $port, $this->rootUser, $this->rootPwd);
            $isMariadb = false;
            $version   = false;

            if ($dbLink) {
                $result = mysqli_query($dbLink, 'SHOW VARIABLES');
                if ($result) {
                    while (false !== ($row = mysqli_fetch_array($result, MYSQLI_NUM))) {
                        if ($row[0] == 'version') {
                            $version = explode('-', $row[1]);
                            $version = count($version) > 1 ? $version[0] : $row[1];
                        }
                        if ($row[0] == 'version_comment' && Str::startsWith(strtolower($row[1]), 'mariadb')) {
                            $isMariadb = true;
                        }
                        if ($isMariadb && $version !== false) {
                            break;
                        }
                    }
                    if (!$isMariadb) {
                        Log::debug($this->getName() . ' port used by another DBMS: ' . $port);
                        if ($showWindow) {
                            $bearsamppWinbinder->messageBoxWarning(
                                sprintf($bearsamppLang->getValue(Lang::PORT_USED_BY_ANOTHER_DBMS), $port),
                                $boxTitle
                            );
                        }
                    } else {
                        Log::debug($this->getName() . ' port ' . $port . ' is used by: ' . $this->getName() . ' ' . $version);
                        if ($showWindow) {
                            $bearsamppWinbinder->messageBoxInfo(
                                sprintf($bearsamppLang->getValue(Lang::PORT_USED_BY), $port, $this->getName() . ' ' . $version),
                                $boxTitle
                            );
                        }

                        return true;
                    }
                }
                mysqli_close($dbLink);
            } else {
                Log::debug($this->getName() . ' port ' . $port . ' is used by another application');
                if ($showWindow) {
                    $bearsamppWinbinder->messageBoxWarning(
                        sprintf($bearsamppLang->getValue(Lang::PORT_NOT_USED_BY), $port),
                        $boxTitle
                    );
                }
            }
        } else {
            Log::debug($this->getName() . ' port ' . $port . ' is not used');
            if ($showWindow) {
                $bearsamppWinbinder->messageBoxError(
                    sprintf($bearsamppLang->getValue(Lang::PORT_NOT_USED), $port),
                    $boxTitle
                );
            }
        }

        return false;
    }

    /**
     * Changes the root password for MariaDB.
     *
     * @param   string  $currentPwd     The current root password.
     * @param   string  $newPwd         The new root password.
     * @param   mixed   $wbProgressBar  The progress bar object for UI updates.
     *
     * @return bool|string True if the password was changed successfully, or an error message if it failed.
     */
    public function changeRootPassword($currentPwd, $newPwd, $wbProgressBar = null)
    {
        global $bearsamppWinbinder;

        $error  = null;
        $dbLink = false;

        try {
            // Connect
            $bearsamppWinbinder->incrProgressBar($wbProgressBar);

            // Since PHP 8.1 mysqli defaults to exception mode (MYSQLI_REPORT_STRICT),
            // so a failed auth throws mysqli_sql_exception instead of returning false.
            // Reset to OFF so calls return false and mysqli_connect_error() is set,
            // keeping the documented bool|string contract and avoiding an uncaught
            // exception that would freeze the WinBinder GUI thread.
            mysqli_report(MYSQLI_REPORT_OFF);

            $dbLink = mysqli_init();
            mysqli_options($dbLink, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
            if (!mysqli_real_connect($dbLink, APP_LOCALHOST, $this->rootUser, $currentPwd, null, $this->port)) {
                throw new \RuntimeException(mysqli_connect_error());
            }

            $bearsamppWinbinder->incrProgressBar($wbProgressBar);

            // Bound metadata-lock/table-lock waits so a password change can
            // never freeze the UI: any lock contention times out in seconds
            // instead of waiting for the server's default (often very large)
            // lock_wait_timeout.
            mysqli_query($dbLink, 'SET SESSION lock_wait_timeout = 5');
            mysqli_query($dbLink, 'SET SESSION innodb_lock_wait_timeout = 5');

            // ALTER USER works reliably across MariaDB 10.3+ and avoids
            // known SET PASSWORD bugs (MDEV-16774, MDEV-17136) and
            // metadata lock contention on the mysql.user table in 10.3.
            // The user and host are given explicitly (not CURRENT_USER()).
            // The password is escaped so an empty (blank) password is
            // allowed: IDENTIFIED BY '' sets a blank password.
            $escapedUser = mysqli_real_escape_string($dbLink, $this->rootUser);
            $escapedPwd  = mysqli_real_escape_string($dbLink, $newPwd);
            $sql         = "ALTER USER '" . $escapedUser . "'@'localhost' IDENTIFIED BY '" . $escapedPwd . "'";

            if (mysqli_query($dbLink, $sql) === false) {
                throw new \RuntimeException(mysqli_error($dbLink));
            }

            // Preserve the existing progress-step count.
            $bearsamppWinbinder->incrProgressBar($wbProgressBar);
            $bearsamppWinbinder->incrProgressBar($wbProgressBar);

            mysqli_close($dbLink);
            $dbLink = false;

            $bearsamppWinbinder->incrProgressBar($wbProgressBar);
        } catch (\Throwable $e) {
            $error = $e->getMessage();

            if ($dbLink) {
                @mysqli_close($dbLink);
            }
        }

        if (!empty($error)) {
            return $error;
        }

        // bearsampp.conf
        $bearsamppWinbinder->incrProgressBar($wbProgressBar);
        $this->setRootPwd($newPwd);

        // conf
        $this->update();
        $bearsamppWinbinder->incrProgressBar($wbProgressBar);

        return true;
    }

    /**
     * Checks if the provided root password is correct.
     *
     * @param   string|null  $currentPwd     The current root password. If null, the stored root password is used.
     * @param   mixed        $wbProgressBar  The progress bar object for UI updates.
     *
     * @return bool|string True if the password is correct, or an error message if it is incorrect.
     */
    public function checkRootPassword($currentPwd = null, $wbProgressBar = null)
    {
        global $bearsamppWinbinder;
        $currentPwd = $currentPwd == null ? $this->rootPwd : $currentPwd;
        $error      = null;

        $bearsamppWinbinder->incrProgressBar($wbProgressBar);

        // Reset mysqli to non-exception mode so a bad password returns false
        // (with mysqli_connect_error() set) instead of throwing an uncaught
        // mysqli_sql_exception that would freeze the WinBinder GUI thread.
        mysqli_report(MYSQLI_REPORT_OFF);

        $dbLink = mysqli_init();
        mysqli_options($dbLink, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
        if (!mysqli_real_connect($dbLink, APP_LOCALHOST, $this->rootUser, $currentPwd, null, $this->port)) {
            $error = mysqli_connect_error();
        }

        $bearsamppWinbinder->incrProgressBar($wbProgressBar);
        if ($dbLink) {
            mysqli_close($dbLink);
        }

        if (!empty($error)) {
            return $error;
        }

        return true;
    }

    /**
     * Switches the version of MariaDB.
     *
     * @param   string  $version     The version to switch to.
     * @param   bool    $showWindow  Whether to show a window with the result.
     *
     * @return bool True if the version was switched successfully, false otherwise.
     */
    public function switchVersion($version, $showWindow = false)
    {
        Log::debug('Switch ' . $this->name . ' version to ' . $version);

        return $this->updateConfig($version, 0, $showWindow);
    }

    /**
     * Updates the configuration for the specified version.
     *
     * @param   string|null  $version     The version to update to. If null, the current version is used.
     * @param   int          $sub         The sub-level for logging indentation.
     * @param   bool         $showWindow  Whether to show a window with the result.
     *
     * @return bool True if the configuration was updated successfully, false otherwise.
     */
    protected function updateConfig($version = null, $sub = 0, $showWindow = false)
    {
        global $bearsamppLang, $bearsamppApps, $bearsamppWinbinder;

        if (!$this->enable) {
            return true;
        }

        $version = $version == null ? $this->version : $version;
        Log::debug(($sub > 0 ? str_repeat(' ', 2 * $sub) : '') . 'Update ' . $this->name . ' ' . $version . ' config');

        $boxTitle = sprintf($bearsamppLang->getValue(Lang::SWITCH_VERSION_TITLE), $this->getName(), $version);

        $conf          = str_replace('mariadb' . $this->getVersion(), 'mariadb' . $version, $this->getConf());
        $bearsamppConf = str_replace('mariadb' . $this->getVersion(), 'mariadb' . $version, $this->bearsamppConf);

        if (!file_exists($conf) || !file_exists($bearsamppConf)) {
            Log::error('bearsampp config files not found for ' . $this->getName() . ' ' . $version);
            if ($showWindow) {
                $bearsamppWinbinder->messageBoxError(
                    sprintf($bearsamppLang->getValue(Lang::BEARSAMPP_CONF_NOT_FOUND_ERROR), $this->getName() . ' ' . $version),
                    $boxTitle
                );
            }

            return false;
        }

        $bearsamppConfRaw = parse_ini_file($bearsamppConf);
        if ($bearsamppConfRaw === false || !isset($bearsamppConfRaw[self::ROOT_CFG_VERSION]) || $bearsamppConfRaw[self::ROOT_CFG_VERSION] != $version) {
            Log::error('bearsampp config file malformed for ' . $this->getName() . ' ' . $version);
            if ($showWindow) {
                $bearsamppWinbinder->messageBoxError(
                    sprintf($bearsamppLang->getValue(Lang::BEARSAMPP_CONF_MALFORMED_ERROR), $this->getName() . ' ' . $version),
                    $boxTitle
                );
            }

            return false;
        }

        // bearsampp.conf
        $this->setVersion($version);

        // conf
        Util::replaceInFile($this->getConf(), array(
            '/^port(.*?)=(.*?)(\d+)/' => 'port = ' . $this->port
        ));

        // phpmyadmin
        $bearsamppApps->getPhpmyadmin()->update($sub + 1);

        return true;
    }

    /**
     * Retrieves the command line output for a given command.
     *
     * @param   string  $cmd  The command to execute.
     *
     * @return array An associative array containing:
     *               - 'syntaxOk' (bool): Whether the command executed without syntax errors.
     *               - 'content' (string|null): The output content of the command.
     */
    public function getCmdLineOutput($cmd)
    {
        $result = array(
            'syntaxOk' => false,
            'content'  => null,
        );

        $bin          = $this->getExe();
        $removeLines  = 0;
        $outputFrom   = '';
        $defaultsFile = null;
        if ($cmd == self::CMD_SYNTAX_CHECK) {
            $outputFrom = '2';
        } elseif ($cmd == self::CMD_VARIABLES) {
            $bin = $this->getAdmin();
            // Keep the root password out of the generated .bat and the process
            // list: pass it through a short-lived client option file instead.
            $defaultsFile = $this->createClientDefaultsFile($this->getRootUser(), $this->getRootPwd(), 'mariadb');
            if ($defaultsFile === false) {
                Log::error('Invalid MariaDB credentials; aborting command line output');

                return $result;
            }
            $removeLines = 2;
        }

        if (file_exists($bin)) {
            try {
                $batchCmd = '"' . Sanitizer::sanitizeQuotedBatchValue($bin) . '"'
                    . ($defaultsFile !== null ? ' --defaults-extra-file="' . Sanitizer::sanitizeQuotedBatchValue($defaultsFile) . '"' : '')
                    . ' ' . $cmd . ' ' . $outputFrom;
                $tmpResult = Batch::exec('mariadbGetCmdLineOutput', $batchCmd, 5);
            } finally {
                $this->deleteClientDefaultsFile($defaultsFile);
            }
            if ($tmpResult !== false && is_array($tmpResult)) {
                $result['syntaxOk'] = empty($tmpResult) || !Str::contains(trim($tmpResult[count($tmpResult) - 1]), '[ERROR]');
                for ($i = 0; $i < $removeLines; $i++) {
                    unset($tmpResult[$i]);
                }
                $result['content'] = trim(str_replace($bin, '', implode(PHP_EOL, $tmpResult)));
            }
        } else {
            $this->deleteClientDefaultsFile($defaultsFile);
        }

        return $result;
    }

    /**
     * Sets the version of the module.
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
     * Retrieves the service associated with the module.
     *
     * @return Win32Service The service object.
     */
    public function getService()
    {
        return $this->service;
    }

    /**
     * Enables or disables the module.
     *
     * @param   bool  $enabled     Whether to enable or disable the module.
     * @param   bool  $showWindow  Whether to show a window with the result.
     */
    public function setEnable($enabled, $showWindow = false)
    {
        global $bearsamppConfig, $bearsamppLang, $bearsamppWinbinder;

        if ($enabled == Config::ENABLED && !is_dir($this->currentPath)) {
            Log::debug($this->getName() . ' cannot be enabled because bundle ' . $this->getVersion() . ' does not exist in ' . $this->currentPath);
            if ($showWindow) {
                $bearsamppWinbinder->messageBoxError(
                    sprintf($bearsamppLang->getValue(Lang::ENABLE_BUNDLE_NOT_EXIST), $this->getName(), $this->getVersion(), $this->currentPath),
                    sprintf($bearsamppLang->getValue(Lang::ENABLE_TITLE), $this->getName())
                );
            }
            $enabled = Config::DISABLED;
        }

        Log::info($this->getName() . ' switched to ' . ($enabled == Config::ENABLED ? 'enabled' : 'disabled'));
        $this->enable = $enabled == Config::ENABLED;
        $bearsamppConfig->replace(self::ROOT_CFG_ENABLE, $enabled);

        $this->reload();
        if ($this->enable) {
            ServiceHelper::installService($this, $this->port, self::CMD_SYNTAX_CHECK, $showWindow);
        } else {
            ServiceHelper::removeService($this->service, $this->name);
        }
    }

    /**
     * Retrieves the error log path for the module.
     *
     * @return string The error log path.
     */
    public function getErrorLog()
    {
        return $this->errorLog;
    }

    /**
     * Retrieves the executable path for the module.
     *
     * @return string The executable path.
     */
    public function getExe()
    {
        return $this->exe;
    }

    /**
     * Retrieves the configuration file path for the module.
     *
     * @return string The configuration file path.
     */
    public function getConf()
    {
        return $this->conf;
    }

    /**
     * Retrieves the port number for the module.
     *
     * @return int The port number.
     */
    public function getPort()
    {
        return $this->port;
    }

    /**
     * Sets the port number for the module.
     *
     * @param   int  $port  The port number to set.
     */
    public function setPort($port)
    {
        $this->replace(self::LOCAL_CFG_PORT, $port);
    }

    /**
     * Retrieves the root user for the module.
     *
     * @return string The root user.
     */
    public function getRootUser()
    {
        return $this->rootUser;
    }

    /**
     * Sets the root user for the module.
     *
     * @param   string  $rootUser  The root user to set.
     */
    public function setRootUser($rootUser)
    {
        $this->replace(self::LOCAL_CFG_ROOT_USER, $rootUser);
    }

    /**
     * Retrieves the root password for the module.
     *
     * @return string The root password.
     */
    public function getRootPwd()
    {
        return $this->rootPwd;
    }

    /**
     * Sets the root password for the module.
     *
     * @param   string  $rootPwd  The root password to set.
     */
    public function setRootPwd($rootPwd)
    {
        $this->replace(self::LOCAL_CFG_ROOT_PWD, $rootPwd);
    }

    /**
     * Retrieves the CLI executable path for the module.
     *
     * @return string The CLI executable path.
     */
    public function getCliExe()
    {
        return $this->cliExe;
    }

    /**
     * Retrieves the admin executable path for the module.
     *
     * @return string The admin executable path.
     */
    public function getAdmin()
    {
        return $this->admin;
    }

    /**
     * Retrieves the data directory path for MariaDB.
     *
     * @return string The data directory path.
     */
    public function getDataDir()
    {
        return $this->currentPath . '/data';
    }

    /**
     * Initializes the MariaDB data directory if needed.
     *
     * @param   string|null  $path     The path to the MariaDB installation. If null, the current path is used.
     * @param   string|null  $version  The version of MariaDB. If null, the current version is used.
     *
     * @return  bool         True if initialization was successful or not needed
     */
    public function initData($path = null, $version = null)
    {
        Log::trace('Starting MariaDB data initialization');
        $startTime = microtime(true);

        $path    = $path != null ? $path : Path::getModuleCurrentPath($this);
        $version = $version != null ? $version : $this->getVersion();
        $dataDir = $path . '/data';

        if (is_dir($dataDir . '/mysql')) {
            Log::trace('MariaDB data directory already initialized');

            return true;
        }

        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0777, true);
            Log::trace('Created MariaDB data directory');
        }

        // Check for init.bat first
        if (file_exists($path . '/init.bat')) {
            Log::trace('Initializing MariaDB via init.bat');
            try {
                Batch::initializeMariadb($path);
            } catch (\Throwable $e) {
                Log::trace('Error during MariaDB initialization via Batch: ' . $e->getMessage());

                return false;
            }
        } else {
            // Use mariadb-install-db.exe
            Log::trace('Initializing MariaDB via mariadb-install-db.exe');
            $installDbExe = $path . '/bin/mariadb-install-db.exe';
            if (!file_exists($installDbExe)) {
                $installDbExe = $path . '/bin/mysql_install_db.exe';
            }

            if (file_exists($installDbExe)) {
                $cmd = '"' . Sanitizer::sanitizeQuotedBatchValue(Path::formatWindowsPath($installDbExe)) . '"';
                $cmd .= ' --datadir="' . Sanitizer::sanitizeQuotedBatchValue(Path::formatWindowsPath($dataDir)) . '"';

                try {
                    Batch::exec('initializeMariadb', $cmd, 60);
                } catch (\Throwable $e) {
                    Log::trace('Error during MariaDB initialization via mariadb-install-db: ' . $e->getMessage());

                    return false;
                }
            } else {
                Log::error('MariaDB initialization failed: No init.bat or mariadb-install-db.exe found');

                return false;
            }
        }

        // Verify initialization
        if (!is_dir($dataDir . '/mysql')) {
            Log::trace('MariaDB initialization appears to have failed: mysql directory still missing');

            return false;
        }

        $totalTime = round(microtime(true) - $startTime, 2);
        Log::trace("MariaDB initialization completed in {$totalTime}s");

        return true;
    }
}
