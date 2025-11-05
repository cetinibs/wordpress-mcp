import { createServer, stdioTransport } from "@modelcontextprotocol/sdk/server/index.js";
import { z } from "zod";
import axios from "axios";

const WP_BASE = process.env.WP_BASE ?? "http://localhost:8000/wp-json/mcp/v1";
const MCP_TOKEN = process.env.MCP_TOKEN ?? "";

async function call(path: string, method: "GET"|"POST"|"PUT" = "GET", data?: any) {
  const url = `${WP_BASE}${path}`;
  const headers: Record<string,string> = { "X-MCP-Token": MCP_TOKEN };
  const resp = await axios({ url, method, data, headers });
  return resp.data;
}

const server = createServer({ name: "mcp-wp-bridge" });

server.tool("getSiteInfo", {
  description: "WordPress site bilgisini getirir",
  inputSchema: z.object({}),
  async handler() {
    return await call("/site");
  }
});

server.tool("createPost", {
  description: "Yazı oluşturur (post)",
  inputSchema: z.object({
    title: z.string(),
    content: z.string().default(""),
    status: z.enum(["draft","publish"]).default("draft"),
    slug: z.string().optional()
  }),
  async handler(input) {
    return await call("/posts", "POST", input);
  }
});

server.tool("createPage", {
  description: "Sayfa oluşturur (page)",
  inputSchema: z.object({
    title: z.string(),
    content: z.string().default(""),
    status: z.enum(["draft","publish"]).default("draft"),
    slug: z.string().optional()
  }),
  async handler(input) {
    return await call("/pages", "POST", input);
  }
});

server.tool("uploadImage", {
  description: "URL ya da base64 ile medya yükler",
  inputSchema: z.object({
    url: z.string().url().optional(),
    base64: z.string().optional(),
    filename: z.string().default("image.jpg"),
    title: z.string().optional()
  }).refine(v => !!(v.url || v.base64), { message: "url ya da base64 gerekli" }),
  async handler(input) {
    return await call("/media", "POST", input);
  }
});

server.tool("listThemes", {
  description: "Temaları listeler",
  inputSchema: z.object({}),
  async handler() {
    return await call("/themes");
  }
});

server.tool("activateTheme", {
  description: "Temayı etkinleştirir",
  inputSchema: z.object({ stylesheet: z.string() }),
  async handler(input) {
    return await call(`/themes/${encodeURIComponent(input.stylesheet)}/activate`, "POST");
  }
});

server.tool("listPlugins", {
  description: "Eklentileri listeler",
  inputSchema: z.object({}),
  async handler() {
    return await call("/plugins");
  }
});

server.tool("togglePlugin", {
  description: "Eklentiyi etkinleştirir/devre dışı bırakır",
  inputSchema: z.object({ plugin: z.string(), action: z.enum(["activate","deactivate"]) }),
  async handler(input) {
    return await call(`/plugins/${encodeURIComponent(input.plugin)}/${input.action}`, "POST");
  }
});

server.tool("listFiles", {
  description: "Tema/eklenti dosyalarını listeler",
  inputSchema: z.object({
    context: z.enum(["theme","plugin"]),
    target: z.string(),
    ext: z.array(z.string()).optional()
  }),
  async handler(input) {
    const params = new URLSearchParams();
    params.set("context", input.context);
    params.set("target", input.target);
    if (input.ext) input.ext.forEach(e => params.append("ext", e));
    return await call(`/files?${params.toString()}`);
  }
});

server.tool("readFile", {
  description: "Dosya içerigini okur",
  inputSchema: z.object({ path: z.string() }),
  async handler(input) {
    const params = new URLSearchParams();
    params.set("path", input.path);
    return await call(`/file?${params.toString()}`);
  }
});

server.tool("writeFile", {
  description: "Dosyayı yeni içerikle yazar",
  inputSchema: z.object({ path: z.string(), content: z.string() }),
  async handler(input) {
    return await call(`/file`, "PUT", input);
  }
});

await server.connect(stdioTransport());
