# Review Request
Review one office DRF or DCN, unlock print/sign, receive the signed hard copy, then continue to registration.

## Layout
- **Back to Request**
- Print preview iframe (supports multi-form previews for **Batch DRF** submissions, and tabs when both DRF/DCN previews apply)
- **Document link for review** (when the requesting office attached an optional Google Docs / Drive link for pre-registration review)
- Title of the submission as the page heading

## RFIU action steps (in order)
1. **Non-originating DCN approval (when shown):** Approve or reject (with reason) revision requests filed by an office other than the document's originating office before unlocking print.
2. **Notify client to print & sign** (or **Resend print & sign notice**) — coordinates paired DRF/DCN notices when both forms are linked.
3. Checkbox: **I have received the signed …**
4. **Return for correction** / **Enable edit for office** — available before receive (can unlock paired DRF/DCN together); hides after receive.
5. **Proceed to Registration** — opens Register Document with intake context (requires register permission).

## Rules
- Do not skip notify/receive gates when the workflow requires them.
- If registration was already started for this request, you are sent to continue that registration.

> [!NOTE]
> Button label is **Proceed to Registration**, not “Forward” or “Approve”.
