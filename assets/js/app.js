document.addEventListener("DOMContentLoaded", function () {
    const sidebar = document.getElementById("appSidebar");
    const overlay = document.getElementById("sidebarOverlay");
    const menuToggle = document.getElementById("menuToggle");
    const sidebarClose = document.getElementById("sidebarClose");

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove("open");
        if (overlay) overlay.classList.remove("active");
    }

    if (menuToggle && sidebar) {
        menuToggle.addEventListener("click", function () {
            sidebar.classList.add("open");
            if (overlay) overlay.classList.add("active");
        });
    }

    if (sidebarClose) {
        sidebarClose.addEventListener("click", closeSidebar);
    }

    if (overlay) {
        overlay.addEventListener("click", closeSidebar);
    }

    document.querySelectorAll(".nav-group-toggle").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const parent = this.closest(".nav-group");
            if (parent) {
                parent.classList.toggle("open");
            }
        });
    });

    // Date range validation helper
    const fromDate = document.querySelector('input[name="from_date"]');
    const toDate = document.querySelector('input[name="to_date"]');
    if (fromDate && toDate) {
        fromDate.addEventListener("change", function () {
            toDate.min = this.value;
            if (toDate.value && toDate.value < this.value) {
                toDate.value = "";
            }
        });
        toDate.addEventListener("change", function () {
            if (fromDate.value && this.value && this.value < fromDate.value) {
                alert("To Date cannot be earlier than From Date.");
                this.value = "";
            }
        });
    }
});
