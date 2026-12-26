import {defineConfig} from 'vite';
import react from '@vitejs/plugin-react';
export default defineConfig({
  base:'./',
  publicDir:false,
  plugins:[react()],
  build:{outDir:'public/mind2-build',emptyOutDir:true,manifest:'manifest.json',rollupOptions:{input:{site:'resources/mind2-builder/frontend/main.jsx',editor:'resources/mind2-builder/frontend/editor.jsx',management:'resources/mind2-builder/frontend/management.jsx'}}},
});
