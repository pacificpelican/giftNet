const byId = (id) => document.getElementById(id);
const organizerUrl = (token) => link('organizer', token);
const historyTarget = document.querySelector('#history-link');
const roundDates = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });
const [mode, token] = location.hash.slice(1).split('=');
let organizer = mode === 'organizer' ? token : '';

function link(kind, key) {
  const url = new URL('./', location.href);
  url.hash = `${kind}=${key}`;
  return url.href;
}

function node(tag, text, className) {
  const element = document.createElement(tag);
  element.textContent = text;
  if (className) element.className = className;
  return element;
}

function showError(message) {
  byId('notice').textContent = message;
  byId('notice').hidden = false;
}

async function request(action, key = '', fields = {}) {
  const response = await fetch('api.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', ...(key && { Authorization: `Bearer ${key}` }) },
    body: JSON.stringify({ action, ...fields }),
  });
  if (!response.headers.get('content-type')?.includes('application/json')) {
    throw new Error('The Gift Net server is unavailable. Please try again later.');
  }
  const data = await response.json();
  if (!response.ok) throw new Error(data.error || 'The request could not be completed.');
  return data;
}

async function copy(text, label) {
  try {
    await navigator.clipboard.writeText(text);
    byId('status').textContent = `Copied ${label}.`;
  } catch {
    const input = byId('copy-input');
    input.value = text;
    byId('copy-dialog').showModal();
    input.focus();
    input.select();
  }
}

function renderHistory(rounds) {
  byId('history').hidden = false;
  byId('top-tag').hidden = true;
  historyTarget.hidden = false;
  byId('form-title').textContent = 'Plan another exchange';
  byId('form-description').textContent = 'Keep or edit the previous roster. This draw uses your group’s history.';
  byId('roster').value = rounds[0].roster.join('\n');
  byId('rounds').replaceChildren(...rounds.map((round, i) => {
    const details = document.createElement('details');
    details.open = i === 0;
    const summary = node('summary', round.title);
    const date = node('time', ` ${roundDates.format(new Date(round.date))}`);
    date.dateTime = round.date;
    summary.append(date);
    const info = node('p', `${round.matches.length} participants · ${round.repeats === 0 ? 'No repeat pairings' : `${round.repeats} repeat ${round.repeats === 1 ? 'pairing' : 'pairings'}`}`, 'muted');
    const list = document.createElement('ul');
    list.className = 'matches';
    for (const match of round.matches) {
      const item = document.createElement('li');
      const names = document.createElement('div');
      names.append(node('strong', match.giver), node('span', ` Gives to ${match.recipient}`, 'muted'));
      const button = node('button', 'Copy private link', 'secondary');
      button.type = 'button';
      button.setAttribute('aria-label', `Copy private link for ${match.giver}`);
      button.addEventListener('click', () => copy(link('claim', match.claim), `the private link for ${match.giver}`));
      item.append(names, button);
      list.append(item);
    }
    details.append(summary, info, list);
    return details;
  }));
}

async function initialize() {
  if (mode !== 'claim' && mode !== 'organizer') {
    byId('workspace').hidden = false;
    return;
  }
  byId('status').textContent = 'Opening your private link…';
  try {
    if (mode === 'claim') {
      const assignment = await request('claim', token);
      byId('claim-title').textContent = assignment.title;
      byId('claim-giver').textContent = `${assignment.giver}, you’re giving to:`;
      byId('claim-recipient').textContent = assignment.recipient;
      byId('claim').hidden = false;
      byId('claim-title').focus();
    } else {
      const { rounds } = await request('organize', organizer);
      renderHistory(rounds);
      byId('workspace').hidden = false;
    }
  } catch (error) {
    showError(error.message);
  } finally {
    byId('status').textContent = '';
  }
}

window.addEventListener('hashchange', () => location.reload());
historyTarget.addEventListener('click', () => byId('history-title').focus());
byId('copy-organizer').addEventListener('click', () => copy(organizerUrl(organizer), 'the organizer link'));
byId('close-dialog').addEventListener('click', () => byId('copy-dialog').close());
byId('exchange-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = byId('draw-button');
  byId('notice').hidden = true;
  byId('status').textContent = 'Drawing names…';
  button.disabled = true;
  try {
    const data = await request(organizer ? 'draw' : 'create', organizer, {
      title: byId('exchange-title').value,
      roster: byId('roster').value,
    });
    if (data.organizer) {
      organizer = data.organizer;
      history.replaceState(null, '', organizerUrl(organizer));
    }
    byId('exchange-title').value = '';
    renderHistory(data.rounds);
    byId('status').textContent = 'Names drawn. Your private links are ready.';
    byId('history-title').focus();
  } catch (error) {
    byId('status').textContent = '';
    showError(error.message);
    byId('notice').scrollIntoView({ block: 'nearest' });
  } finally {
    button.disabled = false;
  }
});

initialize();
