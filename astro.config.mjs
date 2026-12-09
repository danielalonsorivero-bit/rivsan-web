// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';
import vercel from '@astrojs/vercel';
import admin from './admin/integration.mjs';
import solicitudes from './solicitudes/integration.mjs';
import baseLinks from './integrations/base-links.mjs';

// En Vercel (o con ADMIN_SERVIDOR=1) se activa el adaptador: la web sigue siendo estática,
// pero el panel /admin/ se publica con su API como función de servidor (ver admin/integration.mjs).
const servidor = !!process.env.VERCEL || process.env.ADMIN_SERVIDOR === '1';
const base = process.env.BASE_PATH || '/';

// SITE_URL y BASE_PATH permiten publicar la versión de muestra en GitHub Pages
// (https://danielalonsorivero-bit.github.io/rivsan-web/). Sin ellas: dominio propio en la raíz.
export default defineConfig({
  site: process.env.SITE_URL || 'https://rivsantac.com',
  base,
  trailingSlash: 'always',
  // La página de normativa se retiró: su calculadora vive ahora en /calculadora/.
  // Astro no antepone `base` al destino de las redirecciones estáticas.
  // Los cursos de primeros auxilios dejaron de llamarse «Nivel I / II» (petición de los médicos).
  redirects: {
    '/normativa/': `${base.replace(/\/?$/, '/')}calculadora/`,
    '/formacion/primeros-auxilios-tacticos-nivel-1/': `${base.replace(/\/?$/, '/')}formacion/control-de-sangrado/`,
    '/formacion/primeros-auxilios-tacticos-nivel-2/': `${base.replace(/\/?$/, '/')}formacion/primeros-auxilios-tacticos/`,
  },
  adapter: servidor ? vercel() : undefined,
  // admin(): panel en /admin/ con `npm run dev` o en Vercel; demo pública en /panel-demo/ (ambos fuera del sitemap)
  integrations: [
    sitemap({ filter: (page) => !page.includes('/panel-demo/') && !page.includes('/admin/') }),
    admin({ servidor }),
    // solicitudes(): envío del formulario de solicitud con Resend en /api/solicitud/ (dev y Vercel)
    solicitudes({ servidor }),
    baseLinks(),
  ],
});
