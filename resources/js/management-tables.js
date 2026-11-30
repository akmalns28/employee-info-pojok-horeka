import $ from "jquery";
import DataTable from "datatables.net-bs5";
import "datatables.net-bs5/css/dataTables.bootstrap5.css";

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content;

function initializeTable(element) {
    const toolbar = document.querySelector(`[data-table-toolbar="${element.id}"]`);
    const search = toolbar.querySelector("[data-table-search]");
    const sort = toolbar.querySelector("[data-table-sort]");
    const filters = Array.from(toolbar.querySelectorAll("[data-table-filter]"));
    const headers = Array.from(element.querySelectorAll("thead th"));
    const exportButton = toolbar.querySelector("[data-table-export]");
    const filterValues = () => Object.fromEntries(filters.map(filter => [filter.name, filter.value]));

    const columns = headers.map(header => ({
        data: header.dataset.column,
        name: header.dataset.name ?? header.dataset.column,
        orderable: !header.hasAttribute("data-no-order"),
        searchable: !header.hasAttribute("data-no-search"),
        className: header.dataset.cellClass || "",
        defaultContent: "",
        createdCell(cell) {
            cell.dataset.label = header.textContent.trim();
        },
    }));
    const preferredColumn = headers.findIndex(header => header.hasAttribute("data-default-order"));
    const orderColumn = preferredColumn >= 0 ? preferredColumn : columns.findIndex(column => column.orderable);
    const order = orderColumn >= 0 ? [[orderColumn, headers[orderColumn].dataset.defaultOrder || "asc"]] : [];
    const length = [10, 25, 50, 100].includes(Number(element.dataset.pageLength)) ? Number(element.dataset.pageLength) : 10;

    const table = new DataTable(element, {
        processing: true,
        serverSide: true,
        autoWidth: false,
        pageLength: length,
        displayStart: Math.max(0, (Number(element.dataset.page) || 1) - 1) * length,
        lengthMenu: [10, 25, 50, 100],
        order,
        search: { search: search.value },
        layout: { topStart: null, topEnd: null, bottomStart: "info", bottomEnd: ["pageLength", "paging"] },
        language: {
            emptyTable: "Data belum tersedia.",
            zeroRecords: "Data tidak ditemukan.",
            processing: "Memuat…",
            info: "_START_–_END_ dari _TOTAL_",
            infoEmpty: "0 data",
            infoFiltered: "",
            lengthMenu: "_MENU_ per halaman",
            paginate: { first: "Pertama", last: "Terakhir", next: "Berikutnya", previous: "Sebelumnya" },
        },
        ajax: {
            url: element.dataset.source,
            type: "POST",
            headers: { "X-CSRF-TOKEN": csrfToken() },
            data(data) { Object.assign(data, { filters: filterValues() }); },
        },
        columns,
    });

    let searchTimer;
    search.addEventListener("input", () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => table.search(search.value).draw(), 250);
    });
    filters.forEach(filter => filter.addEventListener("change", () => {
        clearTimeout(searchTimer);
        table.search(search.value).draw();
    }));

    if (sort) {
        sort.add(new Option("Urutkan", ""));
        headers.forEach((header, index) => {
            if (!columns[index].orderable) return;
            const label = header.textContent.trim();
            sort.add(new Option(`${label} ↑`, `${index}:asc`));
            sort.add(new Option(`${label} ↓`, `${index}:desc`));
        });
        sort.hidden = false;
        const syncSort = () => {
            const [current] = table.order();
            sort.value = current ? `${current[0]}:${current[1]}` : "";
        };
        syncSort();
        table.on("order", syncSort);
        sort.addEventListener("change", () => {
            const [column, direction] = sort.value.split(":");
            table.order(sort.value ? [[Number(column), direction]] : []).draw();
        });
    }

    exportButton.addEventListener("click", async () => {
        exportButton.disabled = true;
        try {
            const params = table.ajax.params();
            const response = await fetch(element.dataset.source, {
                method: "POST",
                headers: {
                    "Accept": "text/csv",
                    "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                body: $.param({
                    ...params,
                    filters: filterValues(),
                    search: { ...params?.search, value: search.value },
                    order: table.order().map(([column, dir]) => ({ column, dir, name: columns[column].name })),
                    export: 1,
                }),
            });
            if (!response.ok || !response.headers.get("content-type")?.includes("text/csv")) {
                throw new Error("CSV export failed");
            }
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement("a");
            link.href = url;
            link.download = `${element.dataset.filename}.csv`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch {
            window.Swal.fire("Ekspor gagal", "Coba lagi untuk mengunduh data.", "error");
        } finally {
            exportButton.disabled = false;
        }
    });

    document.dispatchEvent(new CustomEvent("management:table-ready", { detail: { element, table } }));
}

document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("table[data-management-table]").forEach(initializeTable);
    document.querySelectorAll("[data-open-on-error]").forEach(modal => window.tabler.Modal.getOrCreateInstance(modal).show());

    document.querySelectorAll("[data-permission-editor]").forEach(editor => {
        const global = editor.querySelector("[data-permission-global]");
        if (!global) return;

        const modules = Array.from(editor.querySelectorAll("[data-permission-module]"), module => ({
            toggle: module.querySelector("[data-permission-all]"),
            permissions: Array.from(module.querySelectorAll('input[name="permissions[]"]:not(:disabled)')),
        }));
        const all = modules.flatMap(module => module.permissions);
        const sync = (toggle, permissions) => {
            const selected = permissions.filter(permission => permission.checked).length;
            toggle.checked = selected > 0 && selected === permissions.length;
            toggle.indeterminate = selected > 0 && selected < permissions.length;
            toggle.disabled = permissions.length === 0;
        };
        const refresh = () => {
            for (const module of modules) sync(module.toggle, module.permissions);
            sync(global, all);
        };

        editor.addEventListener("change", event => {
            const permissions = event.target === global ? all : modules.find(module => module.toggle === event.target)?.permissions;
            permissions?.forEach(permission => { permission.checked = event.target.checked; });
            refresh();
        });
        refresh();
    });

    const divisionEditor = document.querySelector("[data-division-editor]");
    if (divisionEditor) {
        const rows = divisionEditor.querySelector("[data-division-rows]");
        const removals = divisionEditor.querySelector("[data-division-removals]");
        const template = divisionEditor.querySelector("[data-division-template]");
        let nextIndex = rows.children.length;
        divisionEditor.addEventListener("click", event => {
            if (event.target.closest("[data-add-division]")) {
                const row = template.content.cloneNode(true);
                row.querySelectorAll("[id], [name], [for]").forEach(input => {
                    for (const attribute of ["id", "name", "for"]) {
                        const value = input.getAttribute(attribute);
                        if (value) input.setAttribute(attribute, value.replace("__INDEX__", String(nextIndex)));
                    }
                });
                nextIndex++;
                rows.append(row);
                rows.lastElementChild.querySelector("input").focus();
            }
            const remove = event.target.closest("[data-remove-division]");
            if (!remove || remove.disabled) return;
            const row = remove.closest("[data-division-row]");
            const uuid = row.querySelector("[data-division-uuid]")?.value;
            if (uuid) {
                const input = document.createElement("input");
                input.type = "hidden";
                input.name = "remove_divisions[]";
                input.value = uuid;
                removals.append(input);
            }
            row.remove();
        });
    }
});

document.addEventListener("submit", event => {
    const form = event.target.closest("form[data-confirm-delete]");
    if (!form) return;
    event.preventDefault();
    window.Swal.fire({ title: "Hapus data ini?", icon: "warning", showCancelButton: true,
        confirmButtonText: "Hapus", cancelButtonText: "Batal" }).then(result => { if (result.isConfirmed) form.submit(); });
});
