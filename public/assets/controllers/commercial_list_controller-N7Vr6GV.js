import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['status', 'table'];

    connect() {
        this.filter = (settings, _data, index) => {
            if (settings.nTable !== this.tableTarget) {
                return true;
            }

            return this.matches(settings.aoData[index]?.nTr);
        };

        window.jQuery?.fn?.dataTable?.ext.search.push(this.filter);
    }

    disconnect() {
        const filters = window.jQuery?.fn?.dataTable?.ext.search;
        const index = filters?.indexOf(this.filter);
        if (index >= 0) {
            filters.splice(index, 1);
        }
    }

    refresh() {
        const $ = window.jQuery;
        if ($?.fn?.dataTable?.isDataTable(this.tableTarget)) {
            $(this.tableTarget).DataTable().draw();
            return;
        }

        Array.from(this.tableTarget.tBodies[0].rows).forEach((row) => {
            row.hidden = !this.matches(row);
        });
    }

    matches(row) {
        return !this.statusTarget.value || row?.dataset.terrainStatus === this.statusTarget.value;
    }
}
