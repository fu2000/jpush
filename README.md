# 使用方法：
```php
$jpush = JPush::getInstance([
'app_key' => '',
'master_secret' => '',
'log_path' => '日志路径'
]);
$result = $jpush->pushToDevice('极光registration_id', '手动加载测试');
or
$result = $jpush->push('手动加载测试');
```