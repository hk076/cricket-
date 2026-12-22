/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Base URL of the PHP backend, e.g. https://cricket.example.com (optional). */
  readonly VITE_API_BASE?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
