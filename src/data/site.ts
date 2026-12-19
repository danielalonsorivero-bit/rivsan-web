import empresa from './empresa.json';

// Datos generales de la empresa. Los editables (contacto, datos fiscales…) están en
// empresa.json y se cambian desde el panel /admin/ (npm run dev).
// El registro mercantil no se muestra mientras esté vacío (pendiente de los datos definitivos).
export const site = {
  name: 'RIVSAN',
  ...empresa,
  url: 'https://rivsantac.com',
  get phoneHref() {
    return this.phone.replace(/[^\d+]/g, '');
  },
  get address() {
    return `${this.street} · ${this.postalCode} ${this.city}`;
  },
  domains: ['rivsantac.com'],
  partner: { name: 'RE-liON', url: 'https://re-lion.com/' },
};

export type NavLink = { label: string; href: string; desc?: string };
export type NavItem = NavLink & { soon?: boolean; children?: NavLink[] };

// Menú principal. Los elementos con `children` se muestran como desplegable;
// su `href` es el destino en el pie y el enlace «Ver todo» del desplegable.
export const nav: NavItem[] = [
  {
    label: 'Soluciones',
    href: '/simulador/',
    children: [
      { label: 'Simulador VR', href: '/simulador/', desc: 'Entrenamiento inmersivo RE-liON en tu jefatura' },
      { label: 'Jornadas con simulador', href: '/simulador/', desc: 'Equipo e instructores incluidos' },
      { label: 'Primeros auxilios tácticos', href: '/formacion/#auxilios', desc: 'Asistencia bajo amenaza, con Ibero First Responders' },
      { label: 'Uso de la fuerza no letal', href: '/formacion/#fuerza', desc: 'Control, arresto y defensa ante armas' },
    ],
  },
  {
    label: 'Para quién',
    href: '/soluciones/policia-local/',
    children: [
      { label: 'Policía Local', href: '/soluciones/policia-local/', desc: 'Formación continua obligatoria' },
      { label: 'FCSE y unidades especiales', href: '/soluciones/fcse/', desc: 'Intervención en equipo y medición' },
      { label: 'Fuerzas Armadas', href: '/soluciones/defensa/', desc: 'Escuadras y ensayo de misión' },
    ],
  },
  { label: 'Formación', href: '/formacion/' },
  {
    label: 'Recursos',
    href: '/contratar/',
    children: [
      { label: 'Cómo contratar', href: '/contratar/', desc: 'Modalidades y tramitación en tu ayuntamiento' },
      { label: 'Calculadora de ahorro', href: '/calculadora/', desc: 'Lo que te cuesta seguir igual' },
      { label: 'Preguntas frecuentes', href: '/preguntas-frecuentes/', desc: 'Espacio, mareo, datos, acreditación…' },
    ],
  },
  { label: 'Nosotros', href: '/nosotros/' },
];

// Enlaces que solo van en el pie (la tienda vuelve al menú cuando se lance)
export const footerExtra: NavItem[] = [{ label: 'Tienda', href: '/tienda/', soon: true }];
