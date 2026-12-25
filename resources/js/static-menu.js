// Search and filters for the exported menu. The real website does this on the server, in pages/menu.
const form = document.querySelector('form[role="search"]');
const [diet, spice] = form.querySelectorAll('select');
const search = form.querySelector('input[type="search"]');
const available = form.querySelector('ui-checkbox');
const status = document.querySelector('p[role="status"]');
const sections = [...document.querySelectorAll('section[aria-labelledby^="section-"]')];

const chosen = (select) => (select.value ? select.selectedOptions[0].text.trim() : null);

function filter() {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    const [dietLabel, spiceLabel] = [chosen(diet), chosen(spice)];
    let count = 0;

    for (const section of sections) {
        const category = section.querySelector('h2').textContent.toLowerCase();
        let shown = 0;

        for (const dish of section.querySelectorAll('article')) {
            const labels = [...dish.querySelectorAll('li')].map((label) => label.textContent.trim());
            const text = `${category} ${dish.textContent}`.toLowerCase();

            const matches =
                words.every((word) => text.includes(word)) &&
                (!dietLabel || labels.includes(dietLabel) || labels.includes('Vegan')) &&
                (!spiceLabel || labels.includes(spiceLabel)) &&
                (!available.checked || !labels.includes('Sold out'));

            dish.hidden = !matches;
            shown += matches;
        }

        section.hidden = shown === 0;
        count += shown;
    }

    status.textContent = count === 0 ? 'Nothing matches. Try a shorter word or remove a filter.' : `${count} ${count === 1 ? 'dish' : 'dishes'}`;
}

form.addEventListener('submit', (event) => event.preventDefault());
form.addEventListener('input', filter);
form.addEventListener('change', filter);
