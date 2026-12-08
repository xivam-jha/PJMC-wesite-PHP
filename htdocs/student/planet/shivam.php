<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#030712">
<title>Explore the Universe | PJMC Student App</title>
<meta name="description" content="Explore planet Earth in an immersive 3D space experience by PJMC Student App.">

<style>
*{box-sizing:border-box}
html,body{margin:0;width:100%;height:100%;overflow:hidden}
body{
  background:#02040d;color:#fff;
  font-family:Inter,Arial,Helvetica,sans-serif;
}
#space{
  position:fixed;inset:0;width:100%;height:100%;
  display:block;outline:none;
}
.vignette{
  position:fixed;inset:0;pointer-events:none;z-index:1;
  background:radial-gradient(ellipse at center,transparent 25%,rgba(1,4,16,.35) 70%,#02040d 120%);
}
.topbar{
  position:fixed;top:0;left:0;right:0;z-index:3;
  padding:23px 6%;display:flex;align-items:center;
  justify-content:space-between;gap:15px;
}
.brand{font-size:13px;font-weight:800;letter-spacing:2px}
.brand span{display:block;color:#91a4c8;font-size:10px;font-weight:500;letter-spacing:3px;margin-top:5px}
.status{
  font-size:10px;letter-spacing:2px;color:#b8f7dc;
  border:1px solid #2b6e61;border-radius:30px;
  padding:10px 14px;background:#06251e80;
}
.status:before{
  content:"";display:inline-block;width:6px;height:6px;
  border-radius:50%;background:#52ffc1;margin-right:8px;
  box-shadow:0 0 10px #52ffc1;
}
.content{
  position:fixed;z-index:2;left:7%;top:50%;
  transform:translateY(-43%);max-width:390px;
  pointer-events:none;
}
.eyebrow{
  color:#82d9ff;font-size:10px;font-weight:800;
  letter-spacing:5px;margin-bottom:19px;
}
h1{
  margin:0;font-size:clamp(48px,7vw,88px);
  line-height:.94;letter-spacing:-5px;font-weight:850;
  text-shadow:0 4px 35px #0009;
}
h1 span{
  display:block;color:transparent;
  -webkit-text-stroke:1px #b3d8ff;
}
.description{
  max-width:330px;color:#aab9d1;font-size:14px;
  line-height:1.9;margin:24px 0 0;
}
.coming{
  display:inline-flex;align-items:center;gap:10px;
  margin-top:28px;padding:12px 16px;
  border:1px solid #6483b8;border-radius:8px;
  background:#0a1835a8;color:#e0edff;
  font-size:10px;font-weight:800;letter-spacing:3px;
  box-shadow:0 0 28px #306dff18;
}
.coming i{
  width:7px;height:7px;background:#7bbcff;border-radius:50%;
  box-shadow:0 0 12px #7bbcff;
}
.hint{
  position:fixed;z-index:3;bottom:75px;left:0;right:0;
  text-align:center;color:#8295b5;font-size:10px;
  letter-spacing:2px;pointer-events:none;
}
.hint span{color:#e0ebff}
.bottom{
  position:fixed;z-index:3;bottom:0;left:0;right:0;
  padding:19px 6%;display:flex;justify-content:space-between;
  align-items:center;gap:10px;border-top:1px solid #ffffff12;
  color:#72819d;font-size:9px;letter-spacing:2px;
  background:linear-gradient(transparent,#02040d8c);
}
.bottom strong{color:#c4d7f4;font-weight:700}
#loader{
  position:fixed;inset:0;z-index:10;background:#02040d;
  display:flex;align-items:center;justify-content:center;
  flex-direction:column;gap:18px;
  transition:opacity .7s ease,visibility .7s ease;
}
#loader.hide{opacity:0;visibility:hidden;pointer-events:none}
.loader-ring{
  width:48px;height:48px;border-radius:50%;
  border:2px solid #243958;border-top-color:#9adfff;
  animation:spin 1s linear infinite;
}
.loader-title{font-size:10px;letter-spacing:4px;color:#bdd9ff}
#load-error{
  display:none;position:fixed;z-index:11;left:50%;bottom:115px;
  transform:translateX(-50%);width:min(90%,420px);
  text-align:center;font-size:12px;line-height:1.7;
  color:#ffe3a6;background:#201b13ef;
  border:1px solid #77613a;border-radius:10px;padding:12px;
}
@keyframes spin{to{transform:rotate(360deg)}}
@media(max-width:700px){
  .topbar{padding:20px 6%}
  .brand{font-size:11px;letter-spacing:1.5px}
  .status{font-size:8px;padding:8px 10px;letter-spacing:1px}
  .content{left:7%;top:auto;bottom:21%;transform:none;max-width:75%}
  h1{font-size:clamp(47px,14vw,72px);letter-spacing:-3px}
  .eyebrow{font-size:9px;letter-spacing:3px}
  .description{font-size:12px;max-width:290px;margin-top:16px}
  .coming{margin-top:20px;font-size:9px}
  .hint{bottom:65px;font-size:8px;letter-spacing:1px}
  .bottom{padding:15px 5%;font-size:7px;letter-spacing:1px}
}
@media(prefers-reduced-motion:reduce){
  .loader-ring{animation-duration:3s}
}
</style>

<!-- FIX 1: Import map. OrbitControls.js internally does `import ... from 'three'`,
     which the browser can't resolve without this. That was why the loader never stopped. -->
<script type="importmap">
{
  "imports": {
    "three": "https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.js",
    "three/addons/": "https://cdn.jsdelivr.net/npm/three@0.160.0/examples/jsm/"
  }
}
</script>
</head>
<body>

<div id="loader">
  <div class="loader-ring"></div>
  <div class="loader-title">PREPARING YOUR JOURNEY</div>
</div>

<canvas id="space" aria-label="Interactive 3D planet Earth"></canvas>
<div class="vignette"></div>

<header class="topbar">
  <div class="brand">
    PJMC STUDENT APP
    <span>PAWAN JHA MATHEMATICS CLASSES</span>
  </div>
  <div class="status">MISSION INCOMING</div>
</header>

<main class="content">
  <div class="eyebrow">A NEW WORLD AWAITS</div>
  <h1>EXPLORE <span>EARTH.</span></h1>
  <p class="description">
    One planet. Countless wonders. Get ready to explore our
    beautiful blue world in an immersive new experience.
  </p>
  <div class="coming"><i></i> COMING SOON</div>
</main>

<div class="hint">
  <span>DRAG</span> TO ROTATE &nbsp; · &nbsp;
  <span>SCROLL / PINCH</span> TO ZOOM
</div>

<div id="load-error">
  Earth could not be loaded. Please check your internet connection
  and reload the page.
</div>

<footer class="bottom">
  <span>MADE FOR CURIOUS MINDS</span>
  <strong>THE UNIVERSE IS CALLING</strong>
</footer>

<!-- FIX 2: Failsafe in a classic script. Even if the module fails to load
     (CDN blocked, old WebView, no internet), the loader is removed after 8s. -->
<script>
window.__earthStarted = false;
setTimeout(function () {
  if (!window.__earthStarted) {
    document.getElementById('loader').classList.add('hide');
    document.getElementById('load-error').style.display = 'block';
  }
}, 8000);
</script>

<script type="module">
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const canvas = document.getElementById('space');
const loaderScreen = document.getElementById('loader');
const errorBox = document.getElementById('load-error');

let renderer, scene, camera, controls;
let earth, clouds, atmosphere, stars;
let animationFrame;
let lastFrameTime = 0;
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

try {
  init();
  window.__earthStarted = true;
} catch (error) {
  console.error('Earth initialization failed:', error);
  loaderScreen.classList.add('hide');
  errorBox.style.display = 'block';
}

function init() {
  scene = new THREE.Scene();
  scene.background = new THREE.Color(0x02040d);

  camera = new THREE.PerspectiveCamera(
    42, window.innerWidth / window.innerHeight, 0.1, 100
  );
  camera.position.set(0, 0, 4.5);

  renderer = new THREE.WebGLRenderer({
    canvas,
    antialias: true,
    alpha: false,
    powerPreference: 'high-performance'
  });

  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setSize(window.innerWidth, window.innerHeight);
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.15;

  controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.045;
  controls.enablePan = false;
  controls.minDistance = 2.3;
  controls.maxDistance = 8;
  controls.rotateSpeed = 0.55;
  controls.zoomSpeed = 0.7;

  createStars();

  scene.add(new THREE.AmbientLight(0x9bb9ff, 1.25));

  const sunlight = new THREE.DirectionalLight(0xffffff, 3.2);
  sunlight.position.set(-5, 2, 5);
  scene.add(sunlight);

  const blueFill = new THREE.DirectionalLight(0x246cff, 1.0);
  blueFill.position.set(5, -2, -4);
  scene.add(blueFill);

  const textureLoader = new THREE.TextureLoader();
  textureLoader.setCrossOrigin('anonymous');

  // Earth surface: starts as plain blue so the planet is visible
  // immediately, texture is applied as soon as it downloads.
  const earthMaterial = new THREE.MeshPhongMaterial({
    color: 0x2a5fa8,
    shininess: 9,
    specular: new THREE.Color(0x263c59)
  });

  textureLoader.load(
    'https://threejs.org/examples/textures/planets/earth_atmos_2048.jpg',
    (tex) => {
      tex.colorSpace = THREE.SRGBColorSpace;
      earthMaterial.map = tex;
      earthMaterial.color.set(0xffffff);
      earthMaterial.needsUpdate = true;
    },
    undefined,
    (err) => {
      console.error('Earth texture loading error:', err);
      errorBox.style.display = 'block';
    }
  );

  earth = new THREE.Mesh(new THREE.SphereGeometry(1, 96, 96), earthMaterial);
  earth.rotation.y = -0.45;
  earth.rotation.z = 0.04;
  scene.add(earth);

  // Cloud layer
  const cloudMaterial = new THREE.MeshPhongMaterial({
    transparent: true,
    opacity: 0.42,
    depthWrite: false,
    blending: THREE.NormalBlending
  });
  clouds = new THREE.Mesh(new THREE.SphereGeometry(1.009, 96, 96), cloudMaterial);
  clouds.visible = false;
  scene.add(clouds);

  textureLoader.load(
    'https://threejs.org/examples/textures/planets/earth_clouds_1024.png',
    (tex) => {
      cloudMaterial.map = tex;
      cloudMaterial.needsUpdate = true;
      clouds.visible = true;
    },
    undefined,
    (err) => console.warn('Cloud texture unavailable:', err)
  );

  // Atmospheric halo
  atmosphere = new THREE.Mesh(
    new THREE.SphereGeometry(1.055, 96, 96),
    new THREE.ShaderMaterial({
      vertexShader: `
        varying vec3 vNormal;
        varying vec3 vViewPosition;
        void main() {
          vNormal = normalize(normalMatrix * normal);
          vec4 mvPosition = modelViewMatrix * vec4(position, 1.0);
          vViewPosition = -mvPosition.xyz;
          gl_Position = projectionMatrix * mvPosition;
        }
      `,
      fragmentShader: `
        varying vec3 vNormal;
        varying vec3 vViewPosition;
        void main() {
          float intensity = pow(
            0.72 - max(dot(normalize(vNormal),
            normalize(vViewPosition)), 0.0), 3.0
          );
          gl_FragColor = vec4(0.12, 0.48, 1.0, intensity * 0.75);
        }
      `,
      blending: THREE.AdditiveBlending,
      side: THREE.BackSide,
      transparent: true,
      depthWrite: false
    })
  );
  scene.add(atmosphere);

  window.addEventListener('resize', onResize);
  document.addEventListener('visibilitychange', onVisibilityChange);

  animate();

  // FIX 3: Don't wait for textures. Hide loader right after the scene starts
  // rendering; the texture fades in on its own when ready.
  setTimeout(() => loaderScreen.classList.add('hide'), 1200);
}

function createStars() {
  const count = 1800;
  const positions = new Float32Array(count * 3);

  for (let i = 0; i < count; i++) {
    const radius = 12 + Math.random() * 30;
    const theta = Math.random() * Math.PI * 2;
    const phi = Math.acos(2 * Math.random() - 1);

    positions[i * 3] = radius * Math.sin(phi) * Math.cos(theta);
    positions[i * 3 + 1] = radius * Math.cos(phi);
    positions[i * 3 + 2] = radius * Math.sin(phi) * Math.sin(theta);
  }

  const geometry = new THREE.BufferGeometry();
  geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));

  const material = new THREE.PointsMaterial({
    color: 0xc9ddff,
    size: 0.035,
    transparent: true,
    opacity: 0.85,
    sizeAttenuation: true
  });

  stars = new THREE.Points(geometry, material);
  scene.add(stars);
}

function animate(time = 0) {
  animationFrame = requestAnimationFrame(animate);

  const delta = Math.min((time - lastFrameTime) / 1000 || 0, 0.05);
  lastFrameTime = time;

  if (!reducedMotion && document.visibilityState === 'visible') {
    if (earth) earth.rotation.y += delta * 0.075;
    if (clouds) clouds.rotation.y += delta * 0.095;
    if (stars) stars.rotation.y += delta * 0.002;
  }

  controls?.update();
  renderer?.render(scene, camera);
}

function onResize() {
  if (!camera || !renderer) return;
  camera.aspect = window.innerWidth / window.innerHeight;
  camera.updateProjectionMatrix();
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setSize(window.innerWidth, window.innerHeight);
}

function onVisibilityChange() {
  if (document.visibilityState === 'visible') lastFrameTime = 0;
}

window.addEventListener('pagehide', () => {
  cancelAnimationFrame(animationFrame);
  controls?.dispose();
  renderer?.dispose();
});
</script>
</body>
</html>