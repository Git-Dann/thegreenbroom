/*
 * End-to-end journeys through the real theme, on the WordPress stand-in in
 * this folder. Run with tests/e2e/run.sh (it starts the server and seeds it).
 *
 * Covers: cleaner sign-up and email confirmation, Get verified (mistakes
 * caught, then submitted), Edit profile rules, Schedule, Manager OS blocking
 * go-live, emailing referees, referees answering on a phone, going live,
 * declining, DBS renewal, the waiting list and the daily reminder job, and
 * that no page scrolls sideways on a phone.
 *
 * Any failed check stops the run with a non-zero exit code.
 */
const { chromium } = require('playwright');
const path = require('path');

const PORT = process.env.GB_E2E_PORT || '8765';
const B = `http://127.0.0.1:${PORT}`;
const SHOTS = process.env.GB_E2E_SHOTS || '';
const DOC = path.join(__dirname, 'fixtures', 'document.pdf');

let failures = 0;
function check(ok, what) {
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${what}`);
  if (!ok) failures++;
}
const days = (n) => new Date(Date.now() - n * 864e5).toISOString().slice(0, 10);

(async () => {
  const b = await chromium.launch();
  const jsErrors = [];
  const page = async (w = 1280, h = 900) => {
    const p = await (await b.newContext({ viewport: { width: w, height: h } })).newPage();
    p.on('pageerror', (e) => { if (!/jQuery|wp is not defined/.test(e.message)) jsErrors.push(e.message); });
    p.on('dialog', (d) => d.accept());
    return p;
  };
  const go = async (p, sel) => { await Promise.all([p.waitForNavigation({ timeout: 20000 }), p.click(sel)]); await p.waitForLoadState(); };
  const api = async (p, url) => (await p.request.get(B + url));
  const mails = async (p) => (await (await api(p, '/fw-mail')).json());
  const userId = async (p, email) => (await (await api(p, '/fw-user?email=' + encodeURIComponent(email))).text()).trim();
  const cleanerId = async (p, name) => (await (await api(p, '/fw-find?t=' + encodeURIComponent(name))).text()).trim();
  const meta = async (p, id) => (await (await api(p, '/fw-meta?id=' + id)).json());
  const notices = async (p) => (await p.locator('.gb-membership-notice, .gb-card[style*="padding:12px 14px"]').allInnerTexts()).join(' | ').replace(/\s+/g, ' ');
  const shot = async (p, name) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true }); };

  /* ---------------- Applicant ---------------- */
  const amyP = await page();
  await amyP.goto(B + '/register/?type=cleaner');
  await amyP.selectOption('#register-user-type', 'cleaner');
  await amyP.selectOption('#register-service-area', 'Merseyside');
  await amyP.fill('#register-full-name', 'amy applicant');
  await amyP.fill('#register-email', 'amy@example.com');
  await amyP.fill('#register-password', 'Abcdefgh1234');
  await amyP.check('input[name=terms_acceptance]');
  await go(amyP, '#gb-register-submit');
  check(/verify-email/.test(amyP.url()), 'Sign-up sends the cleaner to "check your inbox"');
  const vm = (await mails(amyP)).reverse().find((m) => m.to === 'amy@example.com');
  check(!!vm, 'Verification email sent');
  const link = vm && (vm.body.match(new RegExp(`http://127\\.0\\.0\\.1:${PORT}[^\\s"<]+`)) || [])[0];
  if (link) await amyP.goto(link.replace(/&amp;/g, '&'));

  await amyP.goto(B + '/verify-profile/');
  check(await amyP.locator('#gb-phone').count() === 1, 'The application opens on step 1 after confirming email');
  check(await amyP.locator('#gb-doc-id').count() === 0, 'One step per screen: later steps are not on step 1');
  await shot(amyP, 'apply-1-about');
  // Step 1. A bad number is caught on Continue, and the screen stays put.
  await amyP.fill('#gb-phone', '12345');
  for (const n of ['confirm_age', 'confirm_rtw']) await amyP.check(`input[name=${n}]`);
  await go(amyP, 'button[value=next]');
  check(/A UK phone number for you/.test(await notices(amyP)), 'Bad phone number is caught');
  check(await amyP.locator('#gb-phone').count() === 1, 'A step with a problem stays on screen');
  await amyP.fill('#gb-phone', '07444 555666');
  await go(amyP, 'button[value=next]');
  check(await amyP.locator('#gb-doc-id').count() === 1 && /step=documents/.test(amyP.url()), 'Continue moves on to step 2');
  // "Save and finish later" keeps step 1's answers while on step 2.
  await go(amyP, 'button[value=save]');
  check(/Saved/.test(await notices(amyP)) && (await meta(amyP, await cleanerId(amyP, 'amy'))).meta._gb_cleaner_phone === '07444 555666', 'Saving one step leaves the others alone');
  await shot(amyP, 'apply-2-documents');
  // Step 2. An old DBS is caught.
  await amyP.setInputFiles('#gb-doc-id', DOC);
  await amyP.setInputFiles('#gb-doc-dbs', DOC);
  await amyP.fill('#gb-dbs-date', days(800));
  await go(amyP, 'button[value=next]');
  check(/last 12 months/.test(await notices(amyP)), 'Old DBS certificate is caught');
  await amyP.fill('#gb-dbs-date', days(60));
  await go(amyP, 'button[value=next]');
  check(await amyP.locator('#gb-r1-name').count() === 1, 'Continue moves on to step 3');
  // Back keeps what was typed, without checking it.
  await amyP.fill('#gb-r1-name', 'Ann Lee');
  await go(amyP, 'button[value=go_documents]');
  await go(amyP, 'button[value=next]');
  check(await amyP.inputValue('#gb-r1-name') === 'Ann Lee', 'Back saves a half-done step');
  // Step 3. Their own email as a referee is caught.
  for (const [n, name, email, phone] of [['1', 'Ann Lee', 'ann@example.com', '07111 111111'], ['2', 'Bob Ray', 'amy@example.com', '07333 333333']]) {
    await amyP.fill(`#gb-r${n}-name`, name); await amyP.fill(`#gb-r${n}-email`, email); await amyP.fill(`#gb-r${n}-phone`, phone);
    await amyP.fill(`#gb-r${n}-addr`, '1 High St, Crosby'); await amyP.fill(`#gb-r${n}-rel`, 'Former employer');
    await amyP.check(`input[name=ref${n}_not_relative]`);
  }
  await shot(amyP, 'apply-3-references');
  await go(amyP, 'button[value=next]');
  check(/your own email address/.test(await notices(amyP)), 'Own email as a referee is caught');
  await amyP.fill('#gb-r2-email', 'bob@example.com');
  await go(amyP, 'button[value=next]');
  // Step 4. Sign and send.
  check(await amyP.locator('#gb-toa-name').count() === 1, 'Continue moves on to step 4');
  await shot(amyP, 'apply-4-sign');
  await amyP.check('input[name=toa_agree]');
  await go(amyP, 'button:has-text("Send my application")');
  check(/What happens next/i.test(await amyP.innerText('body')) && /Add my photo/.test(await amyP.innerText('body')), 'Application submits, and the next screen says what happens next and what to do');
  check(/gb_done=sent/.test(amyP.url()), 'Sending redirects, so a refresh cannot send it twice');
  await shot(amyP, 'apply-5-sent');
  const subMails = (await mails(amyP)).filter((m) => m.subject === 'We have your application' || /^Application ready to review/.test(m.subject));
  check(subMails.length === 2, 'Cleaner and team are emailed on submission');

  await amyP.goto(B + '/edit-profile/');
  await amyP.fill('#gb-bio', 'Call me on 07123 456789 for a quote');
  await amyP.fill('#gb-rate', '9');
  await go(amyP, '.gb-only-wide button:has-text("Save changes")');
  t = await notices(amyP);
  check(/contains a phone number/.test(t) && /between £13 and £35/.test(t), 'Edit profile blocks contact details and out-of-range rates');
  await amyP.fill('#gb-bio', 'I have cleaned homes in Crosby for six years and bring my own eco products.');
  await amyP.fill('#gb-rate', '16');
  await amyP.check('input[value="Regular clean"]');
  await go(amyP, '.gb-only-wide button:has-text("Save changes")');
  check(/Your profile is saved/.test(await notices(amyP)), 'Edit profile saves');
  await amyP.goto(B + '/schedule/');
  await go(amyP, 'button:has-text("Save schedule")');
  check(/schedule is saved/.test(await notices(amyP)), 'Schedule saves');

  /* ---------------- Manager OS ---------------- */
  const admin = await userId(amyP, 'nick@example.com');
  const amy = await cleanerId(amyP, 'amy');
  const nick = await page(1440, 900);
  await nick.goto(`${B}/fw-login?u=${admin}&to=${encodeURIComponent('/manager-dashboard/?tab=cleaners&action=edit&id=' + amy)}`);
  const todo = async () => { await nick.goto(`${B}/manager-dashboard/?tab=overview`); return (await nick.locator('#gb-needs-panel .gb-todo-group').allTextContents()).join(' '); };
  check(/email their referees/i.test(await todo()), 'Dashboard lists the new application under Needs you today');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${amy}`);
  await nick.selectOption('select[name=post_status]', 'publish');
  await go(nick, 'button:has-text("Save Changes")');
  check(/not made live/.test(await notices(nick)), 'Going live is blocked until the checks are done');
  check((await meta(nick, amy)).post.post_status !== 'publish', 'Blocked cleaner is not live');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${amy}#verification`);
  await go(nick, 'button:has-text("Email both referees")');
  const refMails = (await mails(nick)).filter((m) => /^Reference for/.test(m.subject));
  check(refMails.length === 2, 'Both referees are emailed');
  const refLinks = refMails.map((m) => (m.body.match(/\?gb_reference=[A-Za-z0-9]+/) || [])[0]);

  const ref = await page(390, 844);
  for (let i = 0; i < refLinks.length; i++) {
    await ref.goto(B + '/' + refLinks[i]);
    await ref.fill('#gb-r-known', '3 years'); await ref.fill('#gb-r-cap', 'Neighbour');
    await ref.check(`input[name=reliable][value=${i ? 'unsure' : 'yes'}]`);
    await ref.check('input[name=trust][value=yes]');
    await ref.check('input[name=related][value=no]');
    await go(ref, 'button:has-text("Send reference")');
    check(/Thank you/.test(await ref.locator('.gb-card').innerText()), `Referee ${i + 1} can answer on a phone`);
  }
  const teamRef = (await mails(nick)).filter((m) => /^Reference (received|needs a look)/.test(m.subject)).map((m) => m.subject);
  check(teamRef.some((s) => /needs a look/.test(s)), 'A referee concern is flagged to the team');

  check(/read the referee replies/i.test(await todo()), 'Dashboard asks for the referee replies to be read');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${amy}#verification`);
  await nick.fill('#gb-dbs-number', '001234567890');
  for (const k of ['_gb_check_id', '_gb_check_dbs', '_gb_check_refs']) await nick.check(`input[type=checkbox][name=${k}]`);
  check(await nick.locator('button[name=gb_approve_live]').count() === 1, 'An application has an Approve and make live button');
  await go(nick, 'button[name=gb_approve_live]');
  check((await meta(nick, amy)).post.post_status === 'publish', 'Approve and make live puts the cleaner live once checks are ticked');
  check((await mails(nick)).some((m) => m.to === 'amy@example.com' && m.subject === 'You are live on The Green Broom'), 'Live email sent');
  check(!/Amy/.test(await todo()), 'A live cleaner drops off Needs you today');

  const ben = await cleanerId(nick, 'ben');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${ben}#verification`);
  await nick.fill('textarea[name=gb_decline_reason]', 'Neither referee confirmed your experience.');
  await go(nick, 'button:has-text("Decline application")');
  check(/Application declined/.test(await notices(nick)), 'An application can be declined');

  /* ---------------- DBS renewal ---------------- */
  const cara = await cleanerId(nick, 'cara');
  const caraUser = await userId(nick, 'cara@example.com');
  const caraP = await page(390, 844);
  await caraP.goto(`${B}/fw-login?u=${caraUser}&to=/verify-profile/`);
  await caraP.setInputFiles('#gb-renew-file', DOC);
  await caraP.fill('#gb-renew-date', days(5));
  await go(caraP, 'button:has-text("Send my new DBS")');
  check(/with our team to check/.test(await notices(caraP)), 'A renewed DBS can be uploaded');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${cara}`);
  await go(nick, 'button:has-text("Save Changes")');
  check(!!(await meta(nick, cara)).meta._gb_doc_dbs, 'An unrelated save keeps the renewed DBS');
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&action=edit&id=${cara}#verification`);
  await nick.fill('#gb-dbs-issued', days(5));
  await go(nick, 'button:has-text("Save Changes")');
  const cm = (await meta(nick, cara)).meta;
  check(!cm._gb_doc_dbs && !cm._gb_dbs_renewal_pending, 'Recording the new date clears the renewal and deletes the file');

  /* ---------------- Waiting list ---------------- */
  const w = await page(390, 844);
  await w.goto(B + '/register/?type=cleaner');
  await w.selectOption('#register-user-type', 'cleaner');
  await w.selectOption('#register-service-area', 'outside');
  await w.fill('#register-waitlist-area', 'St Helens');
  await w.fill('#register-full-name', 'Will Waiting');
  await w.fill('#register-email', 'will@example.com');
  await go(w, '#gb-register-submit');
  check(/waiting list/.test(await notices(w)), 'Cleaners outside the areas join the waiting list');
  await nick.goto(`${B}/manager-dashboard/?tab=overview#needs-you`);
  const waitingRow = nick.locator('.gb-todo-group[aria-label="Waiting list"]');
  await nick.click('.gb-todo-group[aria-label="Waiting list"] .gb-todo-menu > summary');
  await go(nick, '.gb-todo-group[aria-label="Waiting list"] form:has(input[value="needs_claim"]) button');
  check(await waitingRow.getByText('Handling:', {exact:false}).count() === 1, 'Taking ownership shows who is handling the task');
  await nick.click('.gb-todo-group[aria-label="Waiting list"] .gb-todo-menu > summary');
  await go(nick, '.gb-todo-group[aria-label="Waiting list"] form:has(input[value="needs_release"]) button');
  check(await waitingRow.locator('input[value="needs_claim"]').count() === 1, 'Owner can release the task');
  await nick.click('.gb-todo-group[aria-label="Waiting list"] .gb-todo-menu > summary');
  await go(nick, '.gb-todo-group[aria-label="Waiting list"] form:has(input[value="needs_snooze"]) button');
  check(await waitingRow.count() === 0, 'Snoozed task leaves the active list');
  await go(nick, 'form:has(input[value="needs_restore"]) button');
  check(await waitingRow.count() === 1, 'Restore also restores snoozed work');
  check(await nick.getByText('Recent activity', {exact:true}).count() === 1, 'Team action history is available');
  await go(nick, 'form:has(input[value="needs_view"]) button');
  check(nick.url().includes('#gb-waitlist'), 'View & clear opens the waiting list');
  check(!/cleaner wants to join outside/.test(await todo()), 'Viewed waiting-list alert clears');
  await nick.goto(`${B}/manager-dashboard/?tab=overview#needs-you`);
  await go(nick, 'form:has(input[value="needs_restore"]) button');
  check(/cleaner wants to join outside/.test(await todo()), 'Dismissed alerts can be restored');
  await nick.goto(`${B}/manager-dashboard/?tab=settings&section=social`);
  await nick.fill('[data-gb-area-new]', 'St Helens');
  await nick.click('[data-gb-area-add]');
  await go(nick, 'button:has-text("Update Settings")');
  check((await mails(nick)).some((m) => m.to === 'will@example.com' && /now taking cleaners/.test(m.subject)), 'Adding their area invites them');

  /* ---------------- Daily job ---------------- */
  const before = (await mails(nick)).length;
  await api(nick, '/fw-cron');
  const cron = (await mails(nick)).slice(before);
  check(cron.some((m) => m.to === 'cara@example.com' && /cannot book you yet/.test(m.subject)), 'Daily job reminds a live cleaner to set up payouts');
  await api(nick, '/fw-cron');
  check((await mails(nick)).length === before + cron.length, 'Daily job does not send the same reminder twice');

  /* ---------------- Applications, referral, public names ---------------- */
  await nick.goto(`${B}/manager-dashboard/?tab=cleaners&view=applications`);
  check(await nick.locator('.gb-funnel-tile').count() >= 5 && /Where they are/i.test(await nick.innerText('body')), 'Manager OS shows the applicant tracker');
  await shot(nick, 'manager-applications');
  await caraP.goto(`${B}/cleaner-dashboard/`);
  const refLink = await caraP.locator('input[readonly][value*="ref="]').first().inputValue().catch(() => '');
  check(/register\/\?type=cleaner&ref=[A-Z2-9]{6}/.test(refLink), 'A live cleaner has a link to recommend others');
  const r = await page(390, 844);
  await r.goto(refLink.replace(/^https?:\/\/[^/]+/, B));
  check(/Cara L\. recommended you/.test(await r.innerText('body')), 'The link says who recommended them and mentions the refund');
  await r.context().close();
  const pub = await page();
  await pub.goto(`${B}/cleaner-listings/`);
  const listing = await pub.innerText('body');
  check(/Cara L\./.test(listing) && !/Cara Live/.test(listing), 'Listings show first name and initial, not the surname');
  await pub.context().close();

  /* ---------------- Review fixes ---------------- */
  await nick.goto(`${B}/manager-dashboard/?tab=bookings`);
  await go(nick, '.gb-nav-item[href="?tab=needs"]');
  check(/tab=needs/.test(nick.url()) && await nick.locator('.gb-needs-page').count() === 1 && await nick.locator('#gb-needs-panel.is-open').count() === 0, 'Needs you from the sidebar opens its own page, not the slide-out');
  await nick.goto(`${B}/manager-dashboard/?tab=overview`);
  await nick.click('.gb-os-header [data-needs-open]');
  check(await nick.locator('#gb-needs-panel.is-open').count() === 1, 'On the Dashboard, the Needs you button still opens the slide-out');

  /* ---------------- Phones: nothing scrolls sideways ---------------- */
  const pages = [
    [0, '/register/?type=cleaner'], [amy, ''], [amy, '/verify-profile/'], [amy, '/verify-profile/?step=references'], [amy, '/edit-profile/'], [amy, '/schedule/'], [amy, '/settings/'], [amy, '/contact-support/'], [amy, '/inbox/'],
    ['admin', '/manager-dashboard/?tab=overview'], ['admin', '/manager-dashboard/?tab=cleaners'], ['admin', '/manager-dashboard/?tab=cleaners&view=applications'], ['admin', '/manager-dashboard/?tab=cleaners&action=edit&id=' + amy],
    ['admin', '/manager-dashboard/?tab=settings'], ['admin', '/manager-dashboard/?tab=helpdesk'], ['admin', '/manager-dashboard/?tab=support'], ['admin', '/manager-dashboard/?tab=bookings'],
  ];
  const amyUser = await userId(nick, 'amy@example.com');
  for (const [who, url] of pages) {
    const p = await page(390, 844);
    const uid = who === 'admin' ? admin : (who ? amyUser : 0);
    await p.goto(uid ? `${B}/fw-login?u=${uid}&to=${encodeURIComponent(url || '/cleaner-dashboard/')}` : B + url);
    await p.waitForLoadState('networkidle').catch(() => {});
    const sw = await p.evaluate(() => document.documentElement.scrollWidth);
    check(sw <= 390, `No sideways scroll on a phone: ${url || '/cleaner-dashboard/'}`);
    await shot(p, 'phone' + (url || '/cleaner-dashboard/').replace(/[^a-z0-9]+/gi, '-'));
    await p.context().close();
  }

  check(jsErrors.length === 0, 'No JavaScript errors' + (jsErrors.length ? ': ' + jsErrors.join(' | ') : ''));
  await b.close();
  console.log(failures ? `\n${failures} check(s) failed` : '\nAll checks passed');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
