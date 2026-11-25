document.addEventListener("DOMContentLoaded", function () {
    const search = document.querySelector(".petition_search input");
    const body = document.getElementById("petitionTableBody");
    const empty = document.getElementById("noPetitions");
    if (!search || !body) return;

    const rows = Array.from(body.querySelectorAll("tr"));
    const filterRows = function () {
        const query = search.value.trim().toLocaleLowerCase();
        let visible = 0;
        rows.forEach(function (row) {
            const matches = row.textContent.toLocaleLowerCase().includes(query);
            row.hidden = !matches;
            if (matches) visible += 1;
        });
        if (empty) empty.style.display = visible === 0 ? "flex" : "none";
    };

    search.addEventListener("input", filterRows);
    filterRows();
});
