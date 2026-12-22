/**
 * Fumée noire (shader WebGL, bruit fractal déformé) : volutes qui s'enroulent et montent, éclairées
 * par en dessous d'une lueur chaude. Partagée par le fond des pages de jeu (SmokeBackdrop) et les
 * tableaux de la galerie (smokeField).
 */
const VERT = `
attribute vec2 aPos;
void main() { gl_Position = vec4(aPos, 0.0, 1.0); }
`

const FRAG = `
precision mediump float;
uniform vec2 uRes;
uniform float uTime;
uniform float uDensity;
uniform float uVeil;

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
  // voile (tableaux) : fumée seule, transparente entre les volutes (alpha prémultiplié)
  // fumée plus claire et plus couvrante : devant une peinture, elle doit se détacher
  float a = mix(1.0, clamp(smoke * 1.7, 0.0, 0.92), uVeil);
  col = mix(col, col * 2.1 + 0.03, uVeil);
  gl_FragColor = vec4(col * a, a);
}
`

export interface SmokeGl {
  /** dessine une image : `time` en secondes, `density` 1 = normale */
  draw(width: number, height: number, time: number, density?: number): void
  /** libère le contexte */
  lose(): void
}

/** Prépare la fumée sur `canvas` ; null sans WebGL. `veil` : fumée seule sur fond transparent, à
 *  poser devant une image (canevas conservé entre deux images, pour être recopié). */
export function createSmokeGl(canvas: HTMLCanvasElement, veil = false): SmokeGl | null {
  const gl = canvas.getContext('webgl', {
    antialias: false, depth: false, alpha: veil, premultipliedAlpha: true, powerPreference: 'low-power', preserveDrawingBuffer: veil,
  })
  if (!gl) return null
  const compile = (type: number, src: string) => {
    const sh = gl.createShader(type)!
    gl.shaderSource(sh, src)
    gl.compileShader(sh)
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(sh) ?? 'shader')
    return sh
  }
  let program: WebGLProgram
  try {
    program = gl.createProgram()!
    gl.attachShader(program, compile(gl.VERTEX_SHADER, VERT))
    gl.attachShader(program, compile(gl.FRAGMENT_SHADER, FRAG))
    gl.linkProgram(program)
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) throw new Error('link')
  } catch {
    return null
  }
  gl.useProgram(program)
  // un triangle qui couvre tout le canevas
  gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer())
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW)
  const aPos = gl.getAttribLocation(program, 'aPos')
  gl.enableVertexAttribArray(aPos)
  gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0)
  const uRes = gl.getUniformLocation(program, 'uRes')
  const uTime = gl.getUniformLocation(program, 'uTime')
  const uDensity = gl.getUniformLocation(program, 'uDensity')
  gl.uniform1f(gl.getUniformLocation(program, 'uVeil'), veil ? 1 : 0)

  return {
    draw(width, height, time, density = 1) {
      if (canvas.width !== width || canvas.height !== height) { canvas.width = width; canvas.height = height }
      gl.viewport(0, 0, width, height)
      gl.uniform2f(uRes, width, height)
      gl.uniform1f(uTime, time)
      gl.uniform1f(uDensity, density)
      gl.drawArrays(gl.TRIANGLES, 0, 3)
    },
    lose() { gl.getExtension('WEBGL_lose_context')?.loseContext() },
  }
}
