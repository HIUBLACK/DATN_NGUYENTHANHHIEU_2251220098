(() => {
    const threshold = document.getElementById('ai-screening-threshold');
    const range = document.getElementById('ai-screening-range');
    const evaluation = document.getElementById('ai-evaluation-enabled');
    const screening = document.getElementById('ai-screening-enabled');
    if (!threshold || !range || !evaluation || !screening) {
        return;
    }

    function updateRange() {
        range.textContent = `0–${threshold.value} điểm`;
    }

    function updateScreening() {
        screening.disabled = !evaluation.checked;
        if (screening.disabled) {
            screening.checked = false;
        }
    }

    threshold.addEventListener('input', updateRange);
    evaluation.addEventListener('change', updateScreening);
    updateScreening();
    updateRange();
})();
