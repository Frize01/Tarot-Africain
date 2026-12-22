<script setup lang="ts">
/**
 * Fond de fumée noire épaisse (fiche d'un jeu et lobby, posé par App.vue : il reste d'une page à
 * l'autre) : une fumée qui tourne et s'étire lentement vers le
 * haut, éclairée par en dessous d'une lueur chaude (le cachot, ses torches). Calculée par la carte
 * graphique (WebGL, bruit fractal déformé), en basse résolution puis agrandie : légère, y compris
 * sur téléphone. Fixe (ne défile pas avec le contenu).
 *  - en pause quand l'onglet est caché ; immobile si les animations sont réduites ;
 *  - sans WebGL : un dégradé sombre ;
 *  - épaisseur réglée par les pages (cf. composables/smoke : ouverture, épaississement).
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { smokeDensity } from '@/composables/smoke'

const canvas = ref<HTMLCanvasElement | null>(null)
const fallback = ref(false)

/** résolution de calcul : 1/3 de l'écran (la fumée est floue par nature) */
const SCALE = 1 / 3

const VERT = `
attribute vec2 aPos;
void main() { gl_Position = vec4(aPos, 0.0, 1.0); }
`
const FRAG = `
precision mediump float;
uniform vec2 uRes;
uniform float uTime;
uniform float uDensity;

float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
float noise(vec2 p) {
  vec2 i = floor(p), f = fract(p);
  vec2 u = f * f * (3.0 - 2.0 * f);
  return mix(mix(hash(i), hash(i + vec2(1.0, 0.0)), u.x),
             mix(hash(i + vec2(0.0, 1.0)), hash(i + vec2(1.0, 1.0)), u.x), u.y);
}
float fbm(vec2 p) {
  float v = 0.0, a = 0.5;
  mat2 m = mat2(1.6, 1.2, -1.2, 1.6);
  for (int i = 0; i < 5; i++) { v += a * noise(p); p = m * p; a *= 0.5; }
  return v;
}

void main() {
  vec2 uv = gl_FragCoord.xy / uRes.y;
  float t = uTime * 0.035;
  // déformations successives du bruit : volutes qui s'enroulent
  vec2 q = vec2(fbm(uv * 1.4 + vec2(0.0, t)), fbm(uv * 1.4 + vec2(5.2, 1.3) - t * 0.7));
  vec2 r = vec2(fbm(uv * 1.7 + 3.0 * q + vec2(1.7, 9.2) + t * 0.9),
                fbm(uv * 1.7 + 3.0 * q + vec2(8.3, 2.8) - t * 0.6));
  float f = fbm(uv * 1.5 + 2.6 * r + vec2(0.0, -t * 1.6)); // la fumée monte
  float smoke = clamp(smoothstep(0.22, 0.9, f) * uDensity, 0.0, 1.0);

  float y = gl_FragCoord.y / uRes.y;
  vec3 col = mix(vec3(0.008, 0.007, 0.007), vec3(0.20, 0.18, 0.17), smoke * smoke * (3.0 - 2.0 * smoke));
  // lueur chaude venue d'en bas, qui éclaire surtout la fumée
  float ember = pow(1.0 - y, 3.0);
  col += vec3(0.55, 0.22, 0.06) * ember * (0.06 + 0.45 * smoke);
  // bords plus sombres
  vec2 c = gl_FragCoord.xy / uRes - 0.5;
  col *= 1.0 - dot(c, c) * 1.1;
  gl_FragColor = vec4(col, 1.0);
}
`

let gl: WebGLRenderingContext | null = null
let program: WebGLProgram | null = null
let raf = 0
let start = 0
let lastFrame = 0
let uRes: WebGLUniformLocation | null = null
let uTime: WebGLUniformLocation | null = null
let uDensity: WebGLUniformLocation | null = null
let resizer: ResizeObserver | null = null

function compile(type: number, src: string) {
  const sh = gl!.createShader(type)!
  gl!.shaderSource(sh, src)
  gl!.compileShader(sh)
  if (!gl!.getShaderParameter(sh, gl!.COMPILE_STATUS)) throw new Error(gl!.getShaderInfoLog(sh) ?? 'shader')
  return sh
}

function resize() {
  const el = canvas.value
  if (!el || !gl) return
  const w = Math.max(1, Math.round(el.clientWidth * SCALE))
  const h = Math.max(1, Math.round(el.clientHeight * SCALE))
  if (el.width !== w || el.height !== h) { el.width = w; el.height = h }
  gl.viewport(0, 0, w, h)
  draw(performance.now())
}

function draw(now: number) {
  if (!gl || !canvas.value) return
  gl.uniform2f(uRes, canvas.value.width, canvas.value.height)
  // mouvement réduit : une image fixe (pas d'ouverture animée non plus)
  gl.uniform1f(uTime, reducedMotion() ? 40 : 40 + (now - start) / 1000)
  gl.uniform1f(uDensity, reducedMotion() ? 1 : smokeDensity(now))
  gl.drawArrays(gl.TRIANGLES, 0, 3)
}

function loop(now: number) {
  raf = requestAnimationFrame(loop)
  // ~30 images/s suffisent à une fumée lente ; rien quand l'onglet est caché
  if (document.hidden || now - lastFrame < 33) return
  lastFrame = now
  draw(now)
}

onMounted(() => {
  const el = canvas.value
  gl = el?.getContext('webgl', { antialias: false, depth: false, alpha: false, powerPreference: 'low-power' }) ?? null
  if (!el || !gl) { fallback.value = true; return }
  try {
    program = gl.createProgram()!
    gl.attachShader(program, compile(gl.VERTEX_SHADER, VERT))
    gl.attachShader(program, compile(gl.FRAGMENT_SHADER, FRAG))
    gl.linkProgram(program)
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) throw new Error('link')
  } catch {
    fallback.value = true
    return
  }
  gl.useProgram(program)
  // un triangle qui couvre tout l'écran
  const buf = gl.createBuffer()
  gl.bindBuffer(gl.ARRAY_BUFFER, buf)
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW)
  const aPos = gl.getAttribLocation(program, 'aPos')
  gl.enableVertexAttribArray(aPos)
  gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0)
  uRes = gl.getUniformLocation(program, 'uRes')
  uTime = gl.getUniformLocation(program, 'uTime')
  uDensity = gl.getUniformLocation(program, 'uDensity')

  start = performance.now()
  resize()
  resizer = new ResizeObserver(resize)
  resizer.observe(el)
  if (!reducedMotion()) raf = requestAnimationFrame(loop)
})

onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  resizer?.disconnect()
  gl?.getExtension('WEBGL_lose_context')?.loseContext()
  gl = null
})
</script>

<template>
  <div class="smoke" aria-hidden="true">
    <canvas v-if="!fallback" ref="canvas" class="smoke__canvas" />
    <div v-else class="smoke__fallback" />
  </div>
</template>

<style scoped>
.smoke { position: fixed; inset: 0; height: 100lvh; z-index: 0; pointer-events: none; background: #030202; }
.smoke__canvas { display: block; width: 100%; height: 100%; }
.smoke__fallback {
  position: absolute; inset: 0;
  background:
    radial-gradient(ellipse 90% 60% at 50% 110%, rgb(128 51 13 / 0.22), transparent 70%),
    radial-gradient(ellipse 60% 50% at 30% 40%, rgb(40 36 34 / 0.6), transparent 70%),
    radial-gradient(ellipse 60% 50% at 75% 60%, rgb(32 29 28 / 0.6), transparent 70%),
    #030202;
}
</style>
