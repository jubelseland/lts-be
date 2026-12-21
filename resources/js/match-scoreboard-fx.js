import gsap from 'gsap'

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

const isLowEndDevice = () => (navigator.deviceMemory ?? 8) <= 2 || (navigator.hardwareConcurrency ?? 8) <= 2

const confettiScale = () => {
    if (isLowEndDevice()) {
        return 0.2
    }

    return window.innerWidth < 640 ? 0.28 : 0.4
}

const PHI = (1 + Math.sqrt(5)) / 2

const normalize = ([x, y, z]) => {
    const length = Math.hypot(x, y, z)

    return [x / length, y / length, z / length]
}

/**
 * Bidang bola sepak (truncated icosahedron): 12 segi lima di sumbu ikosahedron
 * dan 20 segi enam di pusat sisi ikosahedron. Jarak bidang dihitung dari simpul poliedron.
 */
const cyclic = ([a, b, c]) => [[a, b, c], [b, c, a], [c, a, b]]

const withSigns = ([a, b, c]) => {
    const flip = (value) => (value === 0 ? [0] : [value, -value])

    return flip(a).flatMap((x) => flip(b).flatMap((y) => flip(c).map((z) => [x, y, z])))
}

const unique = (vectors) => vectors.filter((vector, index) => vectors.findIndex((other) => Math.hypot(other[0] - vector[0], other[1] - vector[1], other[2] - vector[2]) < 1e-6) === index)

function buildBallPlanes() {
    const vertices = unique(
        [[0, 1, 3 * PHI], [1, 2 + PHI, 2 * PHI], [PHI, 2, 2 * PHI + 1]].flatMap((seed) => cyclic(seed).flatMap(withSigns)),
    )
    const pentagons = unique(cyclic([0, 1, PHI]).flatMap(withSigns)).map(normalize)
    const hexagons = unique([...withSigns([1, 1, 1]), ...cyclic([1 / PHI, 0, PHI]).flatMap(withSigns)]).map(normalize)
    const support = ([nx, ny, nz]) => Math.max(...vertices.map(([x, y, z]) => x * nx + y * ny + z * nz))
    const planes = [...pentagons, ...hexagons].map((normal) => ({ normal, distance: support(normal) }))

    return { planes, pentagonCount: pentagons.length, vertexCount: vertices.length }
}

const VERTEX_SHADER = `
    varying vec3 vObject;
    varying vec3 vNormalView;
    void main() {
        vObject = normalize(position);
        vNormalView = normalize(normalMatrix * normal);
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
    }
`

const fragmentShader = (count, pentagonCount) => `
    precision highp float;
    uniform vec3 uNormals[${count}];
    uniform float uDistances[${count}];
    varying vec3 vObject;
    varying vec3 vNormalView;
    void main() {
        vec3 p = normalize(vObject);
        float best = 1e9;
        float second = 1e9;
        int bestIndex = 0;
        for (int i = 0; i < ${count}; i++) {
            float d = dot(p, uNormals[i]);
            if (d > 0.0001) {
                float r = uDistances[i] / d;
                if (r < best) {
                    second = best;
                    best = r;
                    bestIndex = i;
                } else if (r < second) {
                    second = r;
                }
            }
        }
        bool pentagon = bestIndex < ${pentagonCount};
        vec3 base = pentagon ? vec3(0.06, 0.07, 0.09) : vec3(0.98, 0.98, 0.97);
        float seam = 1.0 - smoothstep(0.0, 0.035, (second - best) / best);
        vec3 color = mix(base, vec3(0.22, 0.24, 0.28), seam * (pentagon ? 0.0 : 0.85));
        vec3 n = normalize(vNormalView);
        vec3 lightDir = normalize(vec3(-0.45, 0.65, 0.75));
        float diffuse = 0.48 + 0.52 * max(dot(n, lightDir), 0.0);
        vec3 halfVector = normalize(lightDir + vec3(0.0, 0.0, 1.0));
        float spec = pow(max(dot(n, halfVector), 0.0), 40.0) * 0.28;
        float rim = pow(1.0 - max(n.z, 0.0), 2.5) * 0.08;
        gl_FragColor = vec4(color * diffuse + vec3(spec) - vec3(rim), 1.0);
    }
`

async function mountBall(canvas, reduceMotion) {
    const THREE = await import('three')

    let renderer

    try {
        renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true })
    } catch {
        canvas.remove()

        return
    }

    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, isLowEndDevice() ? 1 : 1.5))
    renderer.setSize(canvas.clientWidth || 64, canvas.clientHeight || 64, false)

    const scene = new THREE.Scene()
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 10)
    camera.position.z = 4.2

    const { planes, pentagonCount } = buildBallPlanes()
    const material = new THREE.ShaderMaterial({
        vertexShader: VERTEX_SHADER,
        fragmentShader: fragmentShader(planes.length, pentagonCount),
        uniforms: {
            uNormals: { value: planes.map(({ normal }) => new THREE.Vector3(...normal)) },
            uDistances: { value: planes.map(({ distance }) => distance) },
        },
    })

    const ball = new THREE.Mesh(new THREE.SphereGeometry(1, 64, 48), material)
    ball.rotation.set(0.35, 0.5, 0.1)
    scene.add(ball)

    const render = () => renderer.render(scene, camera)
    render()

    if (reduceMotion) {
        return
    }

    let visible = true
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting
    }).observe(canvas)

    gsap.from(ball.scale, { x: 0, y: 0, z: 0, duration: 0.9, ease: 'back.out(1.8)' })
    gsap.to(ball.position, { y: 0.07, duration: 1.4, ease: 'sine.inOut', yoyo: true, repeat: -1 })

    const frameStep = isLowEndDevice() ? 2 : 1
    let frame = 0

    gsap.ticker.add((time, delta) => {
        if (!visible || document.hidden || frame++ % frameStep !== 0) {
            return
        }

        ball.rotation.y += delta * 0.0011 * frameStep
        ball.rotation.x += delta * 0.0003 * frameStep
        render()
    })
}

const CONFETTI_COLORS = ['#293B91', '#E11D48', '#FACC15', '#10B981', '#38BDF8', '#F97316', '#ffffff']

/**
 * Confetti berjalan lewat Web Animations API: satu animasi transform/opacity per keping
 * yang dijalankan compositor, tanpa pekerjaan JavaScript per frame.
 */
function burst(container, origin, count) {
    const pieces = Math.max(1, Math.round(count * confettiScale()))

    for (let index = 0; index < pieces; index++) {
        const piece = document.createElement('span')
        const size = 6 + Math.random() * 8
        const shape = Math.random()
        const color = CONFETTI_COLORS[Math.floor(Math.random() * CONFETTI_COLORS.length)]

        piece.style.cssText = `position:absolute;left:${origin.x}px;top:${origin.y}px;width:${shape > 0.7 ? size * 0.5 : size}px;height:${shape > 0.85 ? size * 2.4 : size}px;background:${color};border-radius:${shape > 0.55 && shape <= 0.7 ? '50%' : '2px'};`
        container.appendChild(piece)

        const angle = -Math.PI * (0.12 + Math.random() * 0.76)
        const speed = 260 + Math.random() * 520
        const duration = 1900 + Math.random() * 1300
        const dx = Math.cos(angle) * speed
        const rise = Math.sin(angle) * speed * 0.9
        const fall = window.innerHeight * (0.5 + Math.random() * 0.5)
        const spin = (Math.random() > 0.5 ? 1 : -1) * (360 + Math.random() * 720)
        const at = (x, y, turn) => `translate3d(${x}px, ${y}px, 0) rotate(${turn}deg)`

        const animation = piece.animate(
            [
                { offset: 0, transform: at(0, 0, 0), opacity: 1, easing: 'cubic-bezier(0.2, 0.6, 0.4, 1)' },
                { offset: 0.38, transform: at(dx * 0.62, rise, spin * 0.38), easing: 'cubic-bezier(0.5, 0, 0.9, 0.6)' },
                { offset: 0.75, opacity: 1, easing: 'ease-in' },
                { offset: 1, transform: at(dx, rise + fall, spin), opacity: 0 },
            ],
            { duration, fill: 'forwards' },
        )

        animation.onfinish = () => piece.remove()
    }
}

export function celebrate(root, snapshot) {
    if (prefersReducedMotion() || !['home', 'away'].includes(snapshot?.winner)) {
        return
    }

    const teams = root.querySelectorAll('[data-fx="team"]')
    const winnerTeam = [...teams].find((team) => team.dataset.side === snapshot.winner)
    const score = root.querySelector('[data-fx="score"]')
    const container = document.createElement('div')

    container.setAttribute('aria-hidden', 'true')
    container.style.cssText = 'position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:60;'
    document.body.appendChild(container)

    const center = (element) => {
        const box = element.getBoundingClientRect()

        return { x: box.left + box.width / 2, y: box.top + box.height / 2 }
    }

    if (winnerTeam) {
        burst(container, center(winnerTeam.querySelector('img, span') ?? winnerTeam), 90)

        const logo = winnerTeam.querySelector('img, span[aria-hidden]')
        const badge = winnerTeam.querySelector('span.bg-emerald-100')

        if (logo) {
            gsap.fromTo(logo, { scale: 1 }, { scale: 1.18, duration: 0.35, yoyo: true, repeat: 3, ease: 'sine.inOut', clearProps: 'transform' })
        }

        if (badge) {
            gsap.fromTo(badge, { scale: 0.6 }, { scale: 1, duration: 0.7, ease: 'elastic.out(1.1, 0.45)', clearProps: 'transform' })
        }
    }

    if (score) {
        gsap.delayedCall(0.25, () => burst(container, center(score), 70))
    }

    gsap.delayedCall(0.55, () => {
        burst(container, { x: 0, y: window.innerHeight }, 45)
        burst(container, { x: window.innerWidth, y: window.innerHeight }, 45)
    })

    gsap.delayedCall(5, () => container.remove())
}

export function initScoreboardFx(root, snapshot) {
    const reduceMotion = prefersReducedMotion()
    const canvas = root.querySelector('[data-fx-ball]')

    if (canvas) {
        mountBall(canvas, reduceMotion).catch(() => canvas.remove())
        canvas.addEventListener('click', () => celebrate(root, snapshot))
    }

    root.querySelectorAll('[data-fx-celebrate]').forEach((button) => {
        button.addEventListener('click', () => celebrate(root, snapshot))
    })

    if (reduceMotion) {
        return
    }

    const timeline = gsap.timeline({ defaults: { ease: 'power3.out' } })

    timeline
        .from(root.querySelectorAll('[data-fx="team"]'), { y: 24, opacity: 0, duration: 0.6, stagger: 0.12 })
        .from(root.querySelectorAll('[data-fx="digit"]'), { scale: 0.4, opacity: 0, duration: 0.55, stagger: 0.1, ease: 'back.out(2.2)' }, '-=0.35')
        .from(root.querySelectorAll('[data-fx="row"]'), { y: 10, opacity: 0, duration: 0.4, stagger: 0.09 }, '-=0.2')

    const key = 'celebrated:' + (snapshot?.match?.id ?? '')

    if (['home', 'away'].includes(snapshot?.winner) && !window.sessionStorage.getItem(key)) {
        window.sessionStorage.setItem(key, '1')
        gsap.delayedCall(1.1, () => celebrate(root, snapshot))
    }
}

export function initMatchListFx() {
    const cards = document.querySelectorAll('[data-fx-card]')

    if (cards.length === 0 || prefersReducedMotion()) {
        return
    }

    gsap.from(cards, { y: 28, opacity: 0, duration: 0.6, stagger: 0.08, ease: 'power3.out', clearProps: 'transform,opacity' })
}

export function initHeroFx() {
    document.querySelectorAll('[data-fx-pitch]').forEach((svg) => {
        const lines = svg.querySelectorAll('[data-fx-line]')
        const pass = svg.querySelector('[data-fx-pass]')
        const ball = svg.querySelector('[data-fx-ball]')

        if (prefersReducedMotion() || !pass || !ball) {
            return
        }

        lines.forEach((line) => {
            const length = line.getTotalLength()
            line.style.strokeDasharray = length
            line.style.strokeDashoffset = length
        })

        gsap.to(lines, { strokeDashoffset: 0, duration: 1.5, stagger: 0.12, ease: 'power2.out' })

        const length = pass.getTotalLength()
        const progress = { value: 0 }
        const place = () => {
            const point = pass.getPointAtLength(progress.value * length)
            ball.setAttribute('cx', point.x)
            ball.setAttribute('cy', point.y)
        }

        place()
        gsap.to(progress, { value: 1, duration: 3, ease: 'power1.inOut', repeat: -1, yoyo: true, repeatDelay: 0.6, delay: 1.2, onUpdate: place })
    })
}
