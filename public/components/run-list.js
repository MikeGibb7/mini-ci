class RunList extends HTMLElement {

    constructor() {
        super(); this.attachShadow({ mode: 'open' });
        this.selectedId = null;

    }

    connectedCallback() {
        this.refresh();
        this.timer = setInterval(() => this.refresh(), 3000);
    }

    disconnectedCallback() {
        clearInterval(this.timer);
    }

    async refresh() {
        const res = await fetch('/api/runs.php');
        if (!res.ok) {
            return;
        }
        const data = await res.json();
        this.render(data.runs ?? []);
    }

    render(runs) {
        this.shadowRoot.innerHTML = `
      <style>
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 8px; padding: 0.75rem; margin-bottom: 0.5rem; cursor: pointer; }
        .card.active { border-color: #3b82f6; }
        .row { display: flex; justify-content: space-between; font-size: 0.9rem; }
        .badge { padding: 0.15rem 0.5rem; border-radius: 999px; font-size: 0.75rem; text-transform: uppercase; background: #334155; }
        .passed { background: #166534; }
        .failed { background: #991b1b; }
        .running { background: #1d4ed8; }
        .meta { color: #94a3b8; font-size: 0.75rem; margin-top: 0.25rem; }
      </style>
      <h3>Runs</h3>
      ${runs.length === 0 ? '<p class="meta">No runs yet.</p>' : runs.map((r) => `
        <div class="card ${this.selectedId === r.id ? 'active' : ''}" data-id="${r.id}">
          <div class="row">
            <strong>#${r.id} (${r.commit_ref})</strong>
            <span class="badge ${r.status}">${r.status}</span>
          </div>
          <div class="meta">${r.repo_path}</div>
        </div>
      `).join('')}
    `;

        this.shadowRoot.querySelectorAll('.card').forEach((card) => {
            card.addEventListener('click', () => {
                this.selectedId = Number(card.dataset.id);
                this.dispatchEvent(new CustomEvent('run-selected', {
                    detail: { runId: this.selectedId },
                    bubbles: true,
                }));
                this.render(runs);
            });
        });
    }


}
customElements.define('run-list', RunList);