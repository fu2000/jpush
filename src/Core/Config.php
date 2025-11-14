<?php

namespace Fu2000\Jpush\Core;

class Config
{
    private $config;

    public function __construct(array $config = [])
    {
        // 合并默认配置
        $this->config = array_merge([
            'app_key' => '',
            'master_secret' => '',
            'log_path' => '',
            'apns_production' => false, // 是否生产环境（iOS）
        ], $config);

        // 支持从环境变量读取配置（兼容Laravel的.env、原生项目的环境变量）
        $this->config['app_key'] = $this->config['app_key'] ?: getenv('JPUSH_APP_KEY');
        $this->config['master_secret'] = $this->config['master_secret'] ?: getenv('JPUSH_MASTER_SECRET');
    }

    // 获取配置项
    public function get(string $key, $default = null)
    {
        return $this->config[$key] ?? $default;
    }

    // 验证配置是否有效
    public function isValid(): bool
    {
        return !empty($this->config['app_key']) && !empty($this->config['master_secret']);
    }
}