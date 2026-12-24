# 云屿集 · Daily Cloud Collection

[![GitHub stars](https://img.shields.io/github/stars/qianbaidu0721/daily-cloud-collection?style=social)](https://github.com/qianbaidu0721/daily-cloud-collection/stargazers)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Laravel](https://img.shields.io/badge/Laravel-11-red.svg)](https://laravel.com)
[![Vue](https://img.shields.io/badge/Vue-3-green.svg)](https://vuejs.org)

「云屿集」是一套 **每日云朵收集** 全栈方案：微信小程序 + Laravel API + Vue 管理后台。

每天拍一朵云，记录心情与位置，生成分享卡片，在云朵广场与他人共享天空。

## 预览

### 在线体验

| 微信小程序正式版 | 管理后台 |
|:---:|:---:|
| 扫码打开云屿集 | [进入管理后台](https://cloud.chocei.com/admin/)（需管理员账号） |
| [![微信小程序正式版二维码](docs/screenshots/miniprogram-qr.jpg)](docs/screenshots/miniprogram-qr.jpg) | [查看后台仪表盘截图](docs/screenshots/admin-dashboard.png) |

后台体验账号为 `admin`，密码为 `admin123`。

> 使用微信扫描正式版小程序码即可进入云屿集。

### 微信小程序

| 首页 | 云朵日历 | 分享卡片 | 云朵广场 |
|:---:|:---:|:---:|:---:|
| [![今日收集入口与累计收藏](docs/screenshots/home.png)](docs/screenshots/home.png) | [![按日期查看本月收集记录](docs/screenshots/calendar.png)](docs/screenshots/calendar.png) | [![预览云朵照片并保存分享卡片](docs/screenshots/share-card.png)](docs/screenshots/share-card.png) | [![按心情筛选云友分享的照片](docs/screenshots/plaza.png)](docs/screenshots/plaza.png) |

### 管理后台

[![仪表盘展示用户数、云朵数、近七天收集趋势和常用操作](docs/screenshots/admin-dashboard.png)](docs/screenshots/admin-dashboard.png)

## 功能概览

| 模块 | 能力 |
|------|------|
| 小程序 | 每日收集、心情/云型/位置、日历、云朵列表、分享卡片、云朵广场 |
| API | JWT 登录、图片上传、内容安全审核、逆地理编码、分享卡片生成、公开广场 |
| 管理后台 | 用户/云朵/云类型管理、数据统计 |

## 项目结构

```
daily-cloud-collection/
├── app/                 # Laravel 后端
├── miniprogram/         # 微信小程序
├── admin-web/           # Vue 3 + Element Plus 管理端
├── public/admin/        # 管理端构建产物（npm run build 输出，默认 gitignore）
├── database/            # 迁移与种子
├── deploy/              # Nginx 配置示例
└── resources/fonts/     # 分享卡片中文字体（需自行放置）
```

## 快速开始

### 1. 后端 API

```bash
composer install
cp .env.example .env
# 编辑 .env：数据库、WECHAT_APPID/SECRET、AMAP_KEY（逆地理编码，可选）

php artisan key:generate
php artisan jwt:secret
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

健康检查：`GET http://127.0.0.1:8000/api/v1/health`

首次微信登录时，默认昵称为「云朵旅人」。用户可在个人资料页使用微信昵称或自定义昵称。

### 2. 微信小程序

1. 用[微信开发者工具](https://developers.weixin.qq.com/miniprogram/dev/devtools/download.html)打开 `miniprogram/`
2. 复制 `project.config.example.json` 为 `project.config.json`，填入你的 **AppID**
3. 复制 `utils/config.example.js` 为 `utils/config.js`，填入 API 地址
4. 公众平台配置服务器域名（request / uploadFile）

详见 [miniprogram/README.md](miniprogram/README.md)

### 3. 管理后台

```bash
cd admin-web
npm install
cp .env.example .env.development   # 可选，默认代理到本地 8000 端口
npm run dev                          # http://localhost:5173
npm run build                        # 输出到 ../public/admin/
```

默认管理员（`php artisan db:seed` 后）：见 `.env.example` 中 `ADMIN_EMAIL` / `ADMIN_PASSWORD`

详见 [admin-web/README.md](admin-web/README.md)

## 主要 API

前缀：`/api/v1` · 认证：`Authorization: Bearer {token}`

| 方法 | 路径 | 说明 |
|------|------|------|
| POST | `/auth/login` | 微信登录 |
| GET | `/clouds/today` | 今日收集状态 |
| POST | `/clouds/upload` | 上传云朵 |
| GET | `/clouds` | 我的云朵列表 |
| GET | `/clouds/public` | 云朵广场，可用 `mood=1…5` 按公开心情筛选 |
| GET | `/clouds/public/{id}` | 匿名详情，包含公开简介和展示心情，不含私人备注及经纬度 |
| POST / PATCH | `/clouds/{id}/visibility` | 本人设置 `is_public`，公开时可同时更新 `public_caption` 和 `public_mood` |
| POST | `/clouds/classify` | 云型视觉识别（百炼） |
| POST | `/clouds/card` | 生成分享卡片 |
| GET | `/cloud-types` | 云类型列表 |
| GET | `/location/reverse` | 经纬度逆解析 |

### 广场分享

上传和云型识别都会先执行微信图片安全检测，审核失败或检测服务不可用时不会继续处理。图片会压缩到 1 MB 以内以满足同步检测接口要求。上传时设置 `is_public=1`，或在云朵集选择一条记录分享。公开简介 `public_caption` 最长 160 字，新增或修改的非空简介需要微信文本审核通过。审核服务不可用时可留空。公开心情 `public_mood` 可填 1 至 5，留空沿用收藏心情。旧记录不会从私人备注生成简介。

编辑时省略字段会保留原值，传 `null` 可以清空。改为私密后广场不再展示，重新分享或一键共享时会沿用已保存的公开内容。

发布新版小程序前，先更新 API，执行 `php artisan migrate --force` 并刷新路由缓存。确认微信内容审核配置有效后再验证公开简介。

## 后台配置云型识别模型

管理员可在「系统设置 → 云型识别大模型」中选择阿里云百炼、OpenAI、火山方舟豆包或硅基流动，选择预设视觉模型，也可输入平台提供的视觉模型 ID 或豆包 `ep-` 推理接入点 ID。界面提供对应平台的 API Key 申请入口，实际模型可用范围与费用取决于平台和账号权限。

每个平台的 API Key 分别加密保存在 `settings` 表中，读取接口只返回配置状态和脱敏尾号。留空保存时保留该平台原有密钥，首次切换至未配置的平台需要填写密钥。保存后从下一次识别请求起生效，图片会发送到所选服务商。后台不会因保存配置而自动发起收费识别请求。

尚未通过后台保存模型配置时，继续使用原有 `DASHSCOPE_*` 环境变量。超时、思考模式及置信度阈值仍按原环境变量设置，其中思考模式参数只发送给百炼。后台配置不修改 `.env` 文件，也不影响已生成的云型结果。请保留部署环境的 `APP_KEY`，更换时需按 Laravel 密钥轮换方式配置旧密钥，否则已保存的模型密钥将无法解密。

相关管理接口为 `GET /api/admin/v1/system/ai-settings` 与 `POST /api/admin/v1/system/ai-settings`，均要求管理员登录。保存参数包含 `provider`、`model` 和可选的 `api_key`。平台接口地址由服务端预设。

## 生产部署要点

- Web 根目录指向 `public/`
- `php artisan config:cache` / `route:cache`
- `storage/`、`bootstrap/cache/` 可写
- 分享卡片需安装 `intervention/image`，并在 `resources/fonts/` 放置中文字体
- 管理后台：`cd admin-web && npm run build`，访问 `https://域名/admin/`
- 内容安全：在微信公众平台配置消息推送 URL 为 `https://域名/wechat/callback`，Token 与 `.env` 中 `WECHAT_MSG_TOKEN` 一致；确保 `APP_URL` 可公网访问，以便微信拉取图片审核

Nginx 参考：[deploy/nginx.conf.example](deploy/nginx.conf.example)

## 环境变量

见 [.env.example](.env.example)，关键项：

| 变量 | 说明 |
|------|------|
| `WECHAT_APPID` / `WECHAT_SECRET` | 小程序凭证 |
| `FEATURE_SOCIAL_ENABLED` | 广场、公开共享及分享卡片的默认开关，可由管理后台「系统设置 → 广场与分享」覆盖。对所有用户生效。关闭后会禁用相关接口，但不会撤回已保存的图片或让既有静态图片链接失效。 |
| `WECHAT_SEC_CHECK_ENABLED` | 是否启用内容安全（默认 true） |
| `WECHAT_MSG_TOKEN` | 消息推送 Token（图片异步审核回调） |
| `JWT_SECRET` | `php artisan jwt:secret` 生成 |
| `AMAP_KEY` | 高德 Web 服务 Key（逆地理编码） |
| `DASHSCOPE_API_KEY` | 阿里云百炼 API Key（云型识别） |
| `DASHSCOPE_VL_MODEL` | 视觉模型，默认 `qwen3.6-flash` |
| `ADMIN_*` | 管理后台初始账号 |

## 参与贡献

详见 [CONTRIBUTING.md](CONTRIBUTING.md)。

- 报告 Bug：[Issue 模板](https://github.com/qianbaidu0721/daily-cloud-collection/issues/new/choose)
- 协议：[MIT](LICENSE)
- **请勿**将 `.env`、JWT 密钥、微信 Secret 提交到仓库

## 发布版本

| 版本 | 说明 |
|------|------|
| [v1.0.0](https://github.com/qianbaidu0721/daily-cloud-collection/releases/tag/v1.0.0) | 首个开源版本：小程序 + API + 管理后台 |

---

如果这个项目对你有帮助，欢迎 [Star ⭐](https://github.com/qianbaidu0721/daily-cloud-collection/stargazers)
