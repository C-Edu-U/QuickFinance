# QuickFinance — Prototipo de finanzas personales multi-divisa

Demo estática (HTML + CSS + Bootstrap 5 + Chart.js). Sin build, sin dependencias locales:
abre `index.html` en el navegador, o sirve la carpeta con cualquier servidor estático.

```bash
python -m http.server 8000
# http://localhost:8000
```

---

## Páginas

| Archivo | Qué es |
|---|---|
| `index.html` | Landing pública con hero, funciones y CTA |
| `login.html` / `register.html` | Autenticación (split visual + formulario) |
| `dashboard.html` | Pantalla de aterrizaje tras el login: KPIs, flujo de caja, saldos por divisa, presupuestos, movimientos recientes |
| `transactions.html` | Lista completa con búsqueda, filtros combinables, agrupación por día, selección múltiple y panel de detalle |
| `categories.html` | Las 53 categorías + editor con icono, color, grupo y presupuesto |
| `currencies.html` | Saldos por divisa, conciliación, exposición, tasas y conversiones recientes |
| `statistics.html` | Ocho visualizaciones con filtro de fechas + tabla comparativa |
| `accounts.html` | Cuentas (banco, efectivo, exchange, wallet) y tarjetas |
| `budgets.html` | Presupuestos con anillos de progreso y proyección de cierre de mes |
| `settings.html` | Perfil, divisas, apariencia, avisos e importación de datos |

**Atajos:** `Ctrl/Cmd + K` enfoca la búsqueda global · `N` abre el modal de nuevo movimiento · `Esc` cierra.

Tema claro/oscuro con persistencia en `localStorage`. Todo responsive hasta ~360px.

---

## Estructura

```
assets/css/app.css       Design system: tokens, botones, formularios, tablas, badges
assets/css/shell.css     Sidebar, topbar, modales, drawers, grid de la app
assets/css/landing.css   Landing pública + pantallas de auth
assets/js/data.js        Datos de demostración (categorías, divisas, cuentas, movimientos)
assets/js/app.js         Runtime compartido: tema, formato, modales, toasts, shell
assets/js/txmodal.js     Modal de nuevo movimiento (los 5 tipos)
assets/js/charts.js      Configuración de Chart.js, sensible al tema
```

En la versión PHP/Laravel, `data.js` es lo único que se sustituye por respuestas de la API.
El resto de la capa de presentación se traduce casi 1:1 a Blade.

---

## Decisiones de diseño

### 1. Cómo registrar comisiones, cashback, intereses y "gastos pequeños"

**No son un tipo de movimiento aparte: son un gasto o ingreso normal con una etiqueta de rol.**
Crear un tipo propio los sacaría del flujo de caja, y sí afectan a tu dinero real.

En el modal, dentro de *Más detalles*, hay un selector **Tipo de ajuste** con seis roles:

| Ajuste | Dirección | Uso |
|---|---|---|
| Comisión | Gasto | Cargo de banco, exchange o plataforma |
| Cashback | Ingreso | Devolución sobre una compra previa |
| Interés ganado | Ingreso | Rendimiento de ahorro o staking |
| Interés pagado | Gasto | Intereses de tarjeta o préstamo |
| Reembolso | Ingreso | Devolución total o parcial |
| Ajuste de saldo | Ambas | Cuadra el saldo real con el registrado |

Por qué importa: marcados como ajuste, **entran en el saldo pero se excluyen de los promedios
y tendencias de gasto**. Sin esto, un cashback de $4,80 aparece como "ingreso" y ensucia tu tasa
de ahorro; una comisión de $1,85 se mezcla con tu gasto real en comida. En `statistics.html`
el interruptor *Excluir ajustes* controla esa distinción.

Alternativa descartada: campos de comisión incrustados en cada transacción. Funciona para
conversiones (donde sí lo puse, porque el fee es inseparable de la operación) pero no para
comisiones sueltas como el cargo de un cajero, que no pertenecen a ninguna compra.

### 2. Conversiones de divisa y compra/venta de cripto

Se modelan como **movimientos pareados entre dos cuentas**, no como gasto + ingreso.
Cambiar 500 USDT a 1.955.000 COP no te hizo más pobre ni más rico: movió valor entre
dos carteras tuyas.

Cada operación pareada guarda:

- cuenta origen y destino, con su divisa
- importe que sale e importe que entra
- **la tasa aplicada** y la tasa de mercado de ese día
- el spread resultante (lo que realmente te cobró el exchange — visible en `currencies.html`)
- la comisión, en su propia divisa, que sí se registra como gasto en *Comisiones*

Los tres tipos pareados (*Traspaso*, *Conversión*, *Cripto*) comparten formulario porque la
mecánica es idéntica; cambia solo la nota explicativa y cómo se contabiliza el resultado:

- **Traspaso** — misma divisa, sin resultado.
- **Conversión** — divisas distintas; la diferencia contra el mercado va a *ganancia/pérdida de cambio*.
- **Cripto** — ajusta el coste medio de la posición; al vender, la diferencia va a *Ganancia BTC* o *Pérdida cripto*.

Para stablecoins el coste medio es trivial (≈1 USD). Cuando añadas monedas volátiles, la
estructura ya soporta valoración dinámica: solo hay que alimentar `rate` desde una API de precios.

### 3. Saldos por divisa y conciliación

`currencies.html` muestra, para cada moneda, el **saldo esperado** (lo que dice tu registro)
frente al **saldo real** (lo que de verdad tienes). La diferencia se marca en ámbar.

Esta función responde a la pregunta "¿cuánto debería tener en cada divisa?":
si registras todo, ambos cuadran; si no, la diferencia te dice cuánto te falta por registrar.
Es el equivalente a cuadrar la caja, y es lo que las apps de móvil no hacen.

También verás el **efecto del tipo de cambio**: cuánto ganaste o perdiste este mes sin mover
un peso, solo porque las monedas que tienes se movieron. Para alguien que cobra en USDT y
gasta en COP, ese número no es ruido.

### 4. Visualizaciones recomendadas

Cada gráfico responde una pregunta concreta. Descarté los que solo decoran.

| Visualización | Pregunta que responde |
|---|---|
| Línea de patrimonio neto | ¿Voy hacia arriba? |
| Barras ingresos/gastos + línea de ahorro neto | ¿Cuánto retengo cada mes? |
| Dona por categoría | ¿En qué se va el dinero? |
| **Barras apiladas por divisa en el tiempo** | ¿Qué moneda estoy quemando más? *(específica de tu caso)* |
| Barras diarias + media móvil de 7 días | ¿Voy a ritmo o me disparé esta semana? |
| Radar por día de la semana | ¿Los findes me cuestan el doble? |
| Barras de presupuesto vs. gastado | ¿Cumplo el plan? |
| **Barras de efecto FX** | ¿Cuánto me movió la divisa sin yo hacer nada? *(específica de tu caso)* |

La tabla comparativa de abajo cierra el círculo: mes actual vs. anterior vs. media de 6 meses,
con sparkline y porcentaje del total. Es la vista que más se parece a lo que ya haces en Sheets,
pero calculada sola.

### 5. Otras decisiones

- **Importe + divisa como campo protagonista.** Es el dato que siempre cambia; todo lo demás
  tiene valor por defecto razonable. Los campos opcionales (comercio, tarjeta, etiquetas, nota)
  están plegados tras *Más detalles* para que el registro rápido siga siendo de tres toques.
- **Etiquetas en lugar de más categorías.** Para cortes puntuales (un viaje, un proyecto) las
  etiquetas evitan que tu lista de categorías crezca sin control. Entre 15 y 25 categorías
  activas es el rango donde los informes siguen siendo legibles.
- **Guardar y otro.** Al importar un mes de golpe, ahorra cerrar y reabrir el modal.
- **Vistas guardadas.** Combinaciones de filtros frecuentes ("Gastos nómada", "Todo en cripto")
  accesibles en un clic desde `transactions.html`.
- **Conciliación por cuenta además de por divisa**, porque tener 5.160.000 COP repartidos entre
  banco y efectivo no es lo mismo que tenerlos en un solo sitio.

---

## Notas para la implementación en PHP / Laravel

- Guarda **siempre** el importe en su divisa original *y* la tasa de esa fecha. No guardes solo
  el convertido: si cambias de moneda de reporte o corriges una tasa, necesitas el original.
  Los totales convertidos son un campo derivado, no la fuente de verdad.
- Usa enteros (céntimos / satoshis) o `DECIMAL`, nunca `FLOAT`, para importes.
- Un movimiento pareado son dos asientos con un identificador de operación común. Así el saldo
  de cada cuenta sale de una sola suma y las conversiones cuadran por construcción.
- Tabla de tasas históricas indexada por `(divisa, fecha)`; las conversiones antiguas se
  resuelven contra ella, no contra la tasa de hoy.

---

Prototipo de demostración: los datos son ficticios y las acciones no persisten.
