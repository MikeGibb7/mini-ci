class LogViewer extends HTMLElement {
    constructor() {
        super();
        this.attachShadow({ mode: 'open' });
        this.timer = null;
        this.stageId = null;
        this.offset = 0;
    }

    connectedCallback() {
        this.shadowRoot.innerHTML = `
      <style>
        .panel { background: #1e293b; border: 1px solid #334155; border-radius: 8px; padding: 0.75rem; }
        .stages { display: flex; gap: 0.4rem; flex-wrap: wrap; margin-bottom: 0.75rem; }
        button { background: #334155; color: #f8fafc; border: none; border-radius: 6px; padding: 0.35rem 0.65rem; cursor: pointer; font-size: 0.8rem; }
        button.active { background: #3b82f6; }
        pre { background: #020617; padding: 0.75rem; border-radius: 6px; min-height: 240px; max-height: 480px; overflow: auto; white-space: pre-wrap; margin: 0; font-size: 0.85rem; }
      </style>
      <div class="panel">
        <div class="stages" id="stages">Select a run to inspect logs.</div>
        <pre id="output"></pre>
      </div>
    `;
    }

    disconnectedCallback() {
        clearInterval(this.timer);
    }

    async loadRun(runId) {
        clearInterval(this.timer);
        const res = await fetch(`/api/runs.php?run_id=${runId}`);
        const { stages = [] } = await res.json();

        const stagesEl = this.shadowRoot.querySelector('#stages');
        if (stages.length === 0) {
            stagesEl.textContent = 'No stages found for this run.';
            return;
        }

        stagesEl.innerHTML = stages.map((s) =>
            `<button data-id="${s.id}">${s.name} (${s.status})</button>`
        ).join('');

        stagesEl.querySelectorAll('button').forEach((btn) => {
            btn.addEventListener('click', () => {
                stagesEl.querySelectorAll('button').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                this.startStream(Number(btn.dataset.id));
            });
        });

        stagesEl.querySelector('button').click();
    }

    startStream(stageId) {
        clearInterval(this.timer);
        this.stageId = stageId;
        this.offset = 0;
        this.shadowRoot.querySelector('#output').textContent = '';

        const poll = async () => {
            const res = await fetch(`/api/logs.php?stage_id=${this.stageId}&offset=${this.offset}`);
            const { content = '', nextOffset = 0, done = false } = await res.json();
            if (content) {
                this.shadowRoot.querySelector('#output').textContent += content;
            }
            this.offset = nextOffset;
            if (done) {
                clearInterval(this.timer);
            }
        };

        poll();
        this.timer = setInterval(poll, 1000);
    }
}

customElements.define('log-viewer', LogViewer);