# Review Office Request (DRF, DCN & Form / Logbook)
Inspect an office submission, handle approvals or remarks, and proceed to Document Registration.

## Reviewing DRF & DCN Requests
1. **Approvals (when present)**:
   - **Non-Originating Office Revision**: Review the office's submitted **Reason for Revision** and either **Approve** (unlocks print & sign) or **Reject** (with reason).
   - **DRF Date Edit Request**: Review the office's reason and approve or reject the one-time DRF date correction.
2. **Template / Document Link for Review**: If the office attached a Google Docs / Drive link, click **Open document** to comment or **Insert in return** to drop the link into your return remarks.
3. **Notify & Receive**: Notify the office to print & sign (Step 1), confirm signed hard-copy receipt (Step 2), or return for correction (Step 3).
4. **Proceed to Registration**: Unlocks once confirmed. Opens `/dcs/register` prefilled with the request's details and locks the request across all open tabs in real time.

## Reviewing Form & Logbook Requests (Digital)
1. **Open Template**: Review and comment directly on the office's Google Docs / Drive / Sheets link.
2. **Step 1 — Assign Control Details & Send Remarks**:
   - Optionally assign the **Assigned Document No.**, **Effectivity Date**, and **Revision No.**.
   - Click **Insert in remarks** to include the template link, add any **Additional notes / message**, and click **Send remarks to office**.
   - **Proceed to Registration** stays disabled until the office applies your revisions and clicks **Revisions Applied — Resubmit**.
3. **Step 2 — Proceed to Registration**: Opens `/dcs/register` prefilled with `Forms` or `Logbooks`, the Assigned Document No., Title, Effectivity Date, Revision No., Originator, and Source Unit. Saving automatically marks the request as **Registered**.
