const routes = [
  {
    path: '/login',
    component: () => import('pages/LoginPage.vue')
  },
  {
    path: '/',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      { path: '', component: () => import('pages/IndexPage.vue') },
      { path: 'ventas/nueva/:carrito?', component: () => import('pages/ventas/NuevaPage.vue') },
      { path: 'ventas/:carrito(\\d+)?', component: () => import('pages/ventas/IndexPage.vue') },
      { path: 'cajas', component: () => import('pages/cajas/IndexPage.vue') },
      { path: 'cocina/:carrito?', component: () => import('pages/cocina/IndexPage.vue') },
      { path: 'clientes', component: () => import('pages/clientes/IndexPage.vue') },
      { path: 'carritos', component: () => import('pages/carritos/IndexPage.vue') },
      { path: 'productos', component: () => import('pages/productos/IndexPage.vue') },
      { path: 'reportes', component: () => import('pages/reportes/IndexPage.vue') },
      { path: 'usuarios', component: () => import('pages/usuarios/IndexPage.vue') },
      { path: 'roles', component: () => import('pages/roles/IndexPage.vue') },
      { path: 'configuracion', component: () => import('pages/configuracion/IndexPage.vue') }
    ]
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    component: () => import('pages/ErrorNotFound.vue')
  }
]

export default routes
