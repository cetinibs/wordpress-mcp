# MCP Server for WordPress Bridge

Bu MCP sunucusu, `mcp-wp-bridge` WordPress eklentisinin sunduğu REST uçlarını MCP araçlarına dönüştürür.

## Kurulum

```bash
cd mcp-server
npm install
npm run dev
```

Çalıştırmadan önce ortam değişkenlerini ayarlayın:

- `WP_BASE` = `https://site-adresiniz.com/wp-json/mcp/v1`
- `MCP_TOKEN` = WordPress yönetiminde Ayarlar → MCP Bridge altındaki token

```bash
WP_BASE="https://site/wp-json/mcp/v1" MCP_TOKEN="..." npm run dev
```

## Entegrasyon

- Cursor/Windsurf gibi istemcilerde MCP sunucusu, stdio üzerinden başlatılacak şekilde konfigüre edilir (run command = `node dist/index.js` veya `npm run dev`).
- Araç isimleri: `getSiteInfo`, `createPost`, `createPage`, `uploadImage`, `listThemes`, `activateTheme`, `listPlugins`, `togglePlugin`, `listFiles`, `readFile`, `writeFile`.

Not: Admin gerektiren araçlar için WordPress tarafında oturum ve yetkiler doğru olmalıdır (ek token yanında WP kullanıcı oturumu gerektirebilir). Sunucu tarafında yetki, eklentideki `X-MCP-Token` ve WP capability kontrollleri ile yapılmaktadır.
