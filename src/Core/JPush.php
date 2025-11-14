<?php

namespace Fu2000\Jpush\Core;
use Fu2000\Jpush\Core\Exceptions\JPushConfigException;
use Fu2000\Jpush\Core\Exceptions\JPushSendException;
use JPush\Client;
use JPush\Exceptions\JPushException;

/**
 * // 1. 推送给所有用户
 * JPush::push([
 * 'audience' => 'all', // 触发 addAllAudience()
 * 'alert' => '全体用户通知'
 * ]);
 *
 * // 2. 推送给指定设备（registration_id）
 * JPush::push([
 * 'audience' => [
 * 'registration_id' => ['设备ID1', '设备ID2'] // 触发 addAudience('registration_id', [...])
 * ],
 * 'alert' => '指定设备通知'
 * ]);
 */
class JPush
{
    /**
     * 极光客户端实例
     * @var Client
     */
    private $client;

    /**
     * 配置实例
     * @var Config
     */
    private $config;

    /**
     * 单例实例
     * @var self
     */
    private static $instance;

    /**
     * 构造函数：初始化配置和客户端（无框架依赖）
     * @param array $config 推送配置（必须包含app_key和master_secret）
     * @throws JPushConfigException
     */
    public function __construct(array $config)
    {
        // 解析并验证配置（通用配置处理，不依赖框架）
        $this->config = new Config($config);
        if (!$this->config->isValid()) {
            throw new JPushConfigException('配置无效，必须包含app_key和master_secret');
        }

        // 初始化极光官方SDK客户端
        $this->client = new Client(
            $this->config->get('app_key'),
            $this->config->get('master_secret'),
            $this->config->get('log_path', sys_get_temp_dir()) // 日志路径默认系统临时目录
        );
    }

    /**
     * 单例模式：获取实例（避免重复初始化）
     * @param array $config 配置（可选，首次调用必传）
     * @return self
     * @throws JPushConfigException
     */
    public static function getInstance(array $config = []): self
    {
        if (!self::$instance) {
            if (empty($config)) {
                throw new JPushConfigException('首次调用必须传入配置');
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    /**
     * 格式化接收者参数，适配极光 SDK 的 setAudience() 方法
     * @param mixed $audience 接收者参数（'all' 或关联数组）
     * @return array|string 符合要求的接收者格式
     */
    private function formatAudience($audience)
    {
        if (!is_array($audience)) {
            $audience = ['registration_id' => [$audience]];
        }
        // 1. 推送给所有用户（官方用 'all' 表示）
        if ($audience === 'all') {
            return 'all';
        }

        if (is_array($audience)) {
            $formatted = [];
            foreach ($audience as $type => $values) {
                // 确保类型是字符串（如 'registration_id'、'tag'）
                $type = strtolower($type);
                // 确保值是数组（单个设备ID也转为数组）
                if (!is_array($values)) {
                    $values = [$values];
                }
                // 过滤空值
                $values = array_filter($values, function ($v) {
                    return !empty($v) && is_string($v);
                });
                if (!empty($values)) {
                    $formatted[$type] = $values;
                }
            }
            // 若格式化后为空，默认推送给全体用户
            return empty($formatted) ? 'all' : $formatted;
        }

        // 2. 单个设备ID（字符串）：自动转为 registration_id 数组
        if (is_string($audience) && !empty($audience)) {
            return ['registration_id' => [$audience]];
        }

        // 默认为全体用户
        return 'all';
    }

    /**
     * 通用推送方法（支持所有推送场景）
     * @param array $payload 推送内容（如alert、platform、audience等）
     * @return array 极光返回的推送结果
     * @throws JPushSendException
     */
    public function push(array $payload): array
    {
        try {
            $push = $this->client->push();

            // 设置推送平台（默认全平台）
            $platform = $payload['platform'] ?? 'all';
            $push->setPlatform($platform);

            // 设置接收者（默认全体用户）
            $audience = $payload['audience'] ?? 'all';
            if ($audience === 'all') {
                // 推送给所有用户：使用官方快捷方法 addAllAudience()
                $push->addAllAudience();
            } else {
                // 指定接收者：调用对应类型的方法（需 SDK 支持）
                foreach ($audience as $type => $values) {
                    $type = strtolower((string)$type);
                    $values = is_array($values) ? $values : [$values];
                    $values = array_filter($values, function($v) {
                        return is_string($v) && trim($v) !== '';
                    });

                    // 根据类型调用对应方法（极早期 SDK 常用方法）
                    switch ($type) {
                        case 'registration_id':
                            // 设备 ID：调用 addRegistrationId()
                            foreach ($values as $id) {
                                $push->addRegistrationId($id);
                            }
                            break;
                        case 'tag':
                            // 标签：调用 addTag()
                            foreach ($values as $tag) {
                                $push->addTag($tag);
                            }
                            break;
                        case 'alias':
                            // 别名：调用 addAlias()
                            foreach ($values as $alias) {
                                $push->addAlias($alias);
                            }
                            break;
                        // 其他类型（如 tag_and、tag_not 等，按需添加）
                    }
                }
            }

            // 设置推送内容（必填）
            if (empty($payload['alert'])) {
                throw new JPushSendException('推送内容alert不能为空');
            }
            $push->setNotificationAlert($payload['alert']);

            // 可选：设置Android/iOS专属内容
            if (!empty($payload['android'])) {
                $push->androidNotification($payload['alert'], $payload['android']);
            }
            if (!empty($payload['ios'])) {
                $push->iosNotification($payload['alert'], $payload['ios']);
            }

            // 可选：设置额外参数（如消息内容、跳转链接）
            if (!empty($payload['message'])) {
                $push->setMessage(
                    $payload['message']['content'] ?? '',
                    $payload['message']['title'] ?? '',
                    $payload['message']['extras'] ?? []
                );
            }

            // 执行推送
            $response = $push->send();
            return $response;

        } catch (\Exception $e) {
            throw new JPushSendException(
                "推送失败：{$e->getMessage()}",
                $e->getCode(),
                $e
            );
//            throw new JPushSendException("推送失败：{$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * 快捷推送：给指定设备推送文本消息（简化版）
     * @param string $deviceId 设备ID（极光registration_id）
     * @param string $content 推送内容
     * @return array
     * @throws JPushSendException
     */
    public function pushToDevice(string $deviceId='', string $content=''): array
    {
        if (empty($deviceId) || !is_string($deviceId)) {
            throw new JPushSendException('设备ID必须是有效的字符串');
        }
        return $this->push([
            'platform' => 'all',
            'audience' => ['registration_id' => [$deviceId]],
            'alert' => $content,
        ]);
    }

    // 其他快捷方法：pushToAlias（按别名推送）、pushToTag（按标签推送）等
}