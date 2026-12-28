const canvas = document.querySelector('[data-flight-map]');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

if (canvas) {
    const context = canvas.getContext('2d');
    const area = canvas.parentElement;
    let routes = [];
    let cursor = null;
    let frame;

    function resize() {
        const { width, height } = area.getBoundingClientRect();
        const scale = Math.min(window.devicePixelRatio, 2);
        canvas.width = width * scale;
        canvas.height = height * scale;
        context.setTransform(scale, 0, 0, scale, 0, 0);
        routes = [];
        for (let y = 0; y < height + 200; y += 180) {
            for (let x = -160; x < width + 160; x += 290) {
                const offset = Math.sin(x + y) * 52;
                const start = [x + offset, y + 50];
                const end = [x + 220 + offset, y + 100 + Math.cos(x) * 50];
                routes.push({ start, end, bend: 60 + Math.sin(y) * 45 });
            }
        }
        draw(0);
    }

    function draw(time) {
        context.clearRect(0, 0, canvas.width, canvas.height);
        for (const [index, route] of routes.entries()) {
            const [x, y] = route.start;
            const [endX, endY] = route.end;
            const centerX = (x + endX) / 2;
            const centerY = (y + endY) / 2 - route.bend;
            const distance = cursor ? Math.hypot(cursor.x - centerX, cursor.y - centerY) : Infinity;
            const focus = Math.max(0, 1 - distance / 280);
            context.strokeStyle = `rgba(26, 138, 90, ${0.14 + focus * 0.46})`;
            context.beginPath();
            context.moveTo(x, y);
            context.quadraticCurveTo(centerX, centerY, endX, endY);
            context.stroke();

            const progress = (time / 10000 + index * 0.27) % 1;
            const dotX = x + (endX - x) * progress;
            const dotY = y + (endY - y) * progress - 2 * route.bend * progress * (1 - progress);
            context.fillStyle = `rgba(17, 155, 82, ${0.32 + focus * 0.6})`;
            for (const [px, py] of [route.start, route.end, [dotX, dotY]]) {
                context.beginPath();
                context.arc(px, py, 2 + focus * 2, 0, Math.PI * 2);
                context.fill();
            }
        }
        if (cursor) {
            const light = context.createRadialGradient(cursor.x, cursor.y, 0, cursor.x, cursor.y, 140);
            light.addColorStop(0, 'rgba(40, 200, 110, .2)');
            light.addColorStop(1, 'rgba(40, 200, 110, 0)');
            context.fillStyle = light;
            context.fillRect(cursor.x - 140, cursor.y - 140, 280, 280);
        }
    }

    function animate(time) {
        draw(time);
        frame = requestAnimationFrame(animate);
    }

    function motion() {
        cancelAnimationFrame(frame);
        cursor = null;
        if (reducedMotion.matches) draw(0);
        else frame = requestAnimationFrame(animate);
    }

    area.addEventListener('pointermove', event => {
        if (reducedMotion.matches || event.pointerType !== 'mouse') return;
        const rect = area.getBoundingClientRect();
        cursor = { x: event.clientX - rect.left, y: event.clientY - rect.top };
    });
    area.addEventListener('pointerleave', () => { cursor = null; });
    new ResizeObserver(resize).observe(area);
    reducedMotion.addEventListener('change', motion);
    motion();
}
