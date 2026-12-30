// Built from admin/src by `npm run build` in packages/plugins/releases. Do not edit.
var __defProp = Object.defineProperty;
var __getOwnPropNames = Object.getOwnPropertyNames;
var __esm = (fn, res, err) => function __init() {
  if (err) throw err[0];
  try {
    return fn && (res = (0, fn[__getOwnPropNames(fn)[0]])(fn = 0)), res;
  } catch (e) {
    throw err = [e], e;
  }
};
var __export = (target, all) => {
  for (var name in all)
    __defProp(target, name, { get: all[name], enumerable: true });
};

// admin/src/constants.js
var PLUGIN_ID, PERMISSIONS, PENDING_STATUSES, STATUS_VARIANT;
var init_constants = __esm({
  "admin/src/constants.js"() {
    PLUGIN_ID = "releases";
    PERMISSIONS = {
      read: [{ action: "plugin::releases.read", subject: null }],
      create: [{ action: "plugin::releases.create", subject: null }],
      update: [{ action: "plugin::releases.update", subject: null }],
      delete: [{ action: "plugin::releases.delete", subject: null }],
      publish: [{ action: "plugin::releases.publish", subject: null }],
      settingsRead: [{ action: "plugin::releases.settings.read", subject: null }],
      settingsUpdate: [{ action: "plugin::releases.settings.update", subject: null }]
    };
    PENDING_STATUSES = ["empty", "ready", "blocked"];
    STATUS_VARIANT = {
      empty: "neutral",
      ready: "success",
      blocked: "warning",
      done: "success",
      partial: "warning",
      failed: "danger"
    };
  }
});

// admin/src/utils/api.js
import { useCallback, useMemo } from "react";
import { useFetchClient, useNotification } from "@strapi/strapi/admin";
var errorMessage, isAborted, useReleasesApi, useRequest;
var init_api = __esm({
  "admin/src/utils/api.js"() {
    errorMessage = (error) => error?.response?.data?.error?.message ?? error?.message ?? "Something went wrong";
    isAborted = (error) => error?.name === "AbortError" || /aborted/i.test(error?.message ?? "");
    useReleasesApi = () => {
      const { get, post, put, del } = useFetchClient();
      const api = {
        list: useCallback(async (params) => (await get("/releases", { params })).data, [get]),
        findOne: useCallback(async (id) => (await get(`/releases/${id}`)).data.data, [get]),
        create: useCallback(async (body) => (await post("/releases", body)).data.data, [post]),
        update: useCallback(async (id, body) => (await put(`/releases/${id}`, body)).data.data, [put]),
        remove: useCallback(async (id) => (await del(`/releases/${id}`)).data.data, [del]),
        refresh: useCallback(async (id) => (await post(`/releases/${id}/refresh`)).data.data, [post]),
        publish: useCallback(async (id) => (await post(`/releases/${id}/publish`)).data.data, [post]),
        fromSkipped: useCallback(async (id) => (await post(`/releases/${id}/skipped-release`)).data.data, [post]),
        entries: useCallback(async (id) => (await get(`/releases/${id}/entries`)).data.data, [get]),
        addEntries: useCallback(async (id, entries) => (await post(`/releases/${id}/entries`, { entries })).data.data, [post]),
        setEntryAction: useCallback(
          async (id, entryId, action) => (await put(`/releases/${id}/entries/${entryId}`, { action })).data.data,
          [put]
        ),
        removeEntry: useCallback(async (id, entryId) => (await del(`/releases/${id}/entries/${entryId}`)).data.data, [del]),
        ofDocument: useCallback(async (params) => (await get("/releases/entries", { params })).data.data, [get]),
        settings: useCallback(async () => (await get("/releases/settings")).data.data, [get]),
        saveSettings: useCallback(async (body) => (await put("/releases/settings", body)).data.data, [put])
      };
      return useMemo(() => api, Object.values(api));
    };
    useRequest = () => {
      const { toggleNotification } = useNotification();
      return useCallback(
        async (request, success) => {
          try {
            const result = await request();
            if (success) {
              toggleNotification({ type: "success", message: success });
            }
            return result;
          } catch (error) {
            if (isAborted(error)) {
              return void 0;
            }
            toggleNotification({ type: "danger", message: errorMessage(error) });
            return void 0;
          }
        },
        [toggleNotification]
      );
    };
  }
});

// admin/src/utils/timezone.js
var timezones, browserTimezone, offsetAt, zonedToIso, isoToZoned, formatInZone;
var init_timezone = __esm({
  "admin/src/utils/timezone.js"() {
    timezones = () => {
      const zones = typeof Intl.supportedValuesOf === "function" ? Intl.supportedValuesOf("timeZone") : [];
      return ["UTC", ...zones.filter((zone) => zone !== "UTC")];
    };
    browserTimezone = () => Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";
    offsetAt = (instant, timeZone) => {
      const parts = Object.fromEntries(
        new Intl.DateTimeFormat("en-US", {
          timeZone,
          hourCycle: "h23",
          year: "numeric",
          month: "2-digit",
          day: "2-digit",
          hour: "2-digit",
          minute: "2-digit",
          second: "2-digit"
        }).formatToParts(new Date(instant)).map(({ type, value }) => [type, value])
      );
      const asUtc = Date.UTC(+parts.year, +parts.month - 1, +parts.day, +parts.hour, +parts.minute, +parts.second);
      return asUtc - Math.floor(instant / 1e3) * 1e3;
    };
    zonedToIso = (local, timeZone) => {
      const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(local ?? "");
      if (!match) {
        return null;
      }
      const [, year, month, day, hour, minute] = match.map(Number);
      const wall = Date.UTC(year, month - 1, day, hour, minute);
      let instant = wall - offsetAt(wall, timeZone);
      instant = wall - offsetAt(instant, timeZone);
      return new Date(instant).toISOString();
    };
    isoToZoned = (iso, timeZone) => {
      if (!iso) {
        return "";
      }
      const instant = Date.parse(iso);
      return new Date(instant + offsetAt(instant, timeZone)).toISOString().slice(0, 16);
    };
    formatInZone = (iso, timeZone, locale) => {
      if (!iso) {
        return null;
      }
      const zone = timeZone || "UTC";
      const formatted = new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone: zone }).format(new Date(iso));
      return `${formatted} (${zone})`;
    };
  }
});

// admin/src/utils/translate.js
import { useIntl } from "react-intl";
var translationId, useT;
var init_translate = __esm({
  "admin/src/utils/translate.js"() {
    init_constants();
    translationId = (id) => `${PLUGIN_ID}.${id}`;
    useT = () => {
      const { formatMessage } = useIntl();
      return (id, defaultMessage, values) => formatMessage({ id: translationId(id), defaultMessage }, values);
    };
  }
});

// admin/src/utils/content-types.js
import { useEffect as useEffect2, useState as useState2 } from "react";
import { useFetchClient as useFetchClient2 } from "@strapi/strapi/admin";
var cached, useContentTypes, editViewPath;
var init_content_types = __esm({
  "admin/src/utils/content-types.js"() {
    cached = null;
    useContentTypes = () => {
      const { get } = useFetchClient2();
      const [byUid, setByUid] = useState2({});
      useEffect2(() => {
        cached ?? (cached = get("/content-manager/content-types").then(
          ({ data }) => Object.fromEntries(
            (data.data ?? []).map((type) => [
              type.uid,
              {
                displayName: type.info?.displayName ?? type.uid,
                kind: type.kind,
                draftAndPublish: type.options?.draftAndPublish === true
              }
            ])
          ),
          () => {
            cached = null;
            return {};
          }
        ));
        let active = true;
        cached.then((types) => active && setByUid(types));
        return () => {
          active = false;
        };
      }, [get]);
      return byUid;
    };
    editViewPath = (contentType, kind, documentId, locale) => {
      const query = locale ? `?plugins[i18n][locale]=${encodeURIComponent(locale)}` : "";
      return kind === "singleType" ? `/content-manager/single-types/${contentType}${query}` : `/content-manager/collection-types/${contentType}/${documentId}${query}`;
    };
  }
});

// admin/src/components/ConfirmDialog.jsx
import { Button as Button2, Dialog } from "@strapi/design-system";
import { WarningCircle } from "@strapi/icons";
import { jsx as jsx3, jsxs as jsxs3 } from "react/jsx-runtime";
var ConfirmDialog;
var init_ConfirmDialog = __esm({
  "admin/src/components/ConfirmDialog.jsx"() {
    init_translate();
    ConfirmDialog = ({ open, title, children, confirmLabel, variant = "danger-light", onConfirm, onClose }) => {
      const t = useT();
      return /* @__PURE__ */ jsx3(Dialog.Root, { open, onOpenChange: (next) => !next && onClose(), children: /* @__PURE__ */ jsxs3(Dialog.Content, { children: [
        /* @__PURE__ */ jsx3(Dialog.Header, { children: title }),
        /* @__PURE__ */ jsx3(Dialog.Body, { icon: /* @__PURE__ */ jsx3(WarningCircle, { fill: "danger600" }), children }),
        /* @__PURE__ */ jsxs3(Dialog.Footer, { children: [
          /* @__PURE__ */ jsx3(Dialog.Cancel, { children: /* @__PURE__ */ jsx3(Button2, { fullWidth: true, variant: "tertiary", children: t("form.cancel", "Cancel") }) }),
          /* @__PURE__ */ jsx3(Dialog.Action, { children: /* @__PURE__ */ jsx3(Button2, { fullWidth: true, variant, onClick: onConfirm, children: confirmLabel }) })
        ] })
      ] }) });
    };
  }
});

// admin/src/components/ReleaseModal.jsx
import { useEffect as useEffect4, useMemo as useMemo2, useState as useState4 } from "react";
import { Button as Button3, Checkbox, Field as Field2, Flex as Flex3, Modal as Modal2, Radio as Radio2, SingleSelect as SingleSelect2, SingleSelectOption as SingleSelectOption2, TextInput } from "@strapi/design-system";
import { jsx as jsx4, jsxs as jsxs4 } from "react/jsx-runtime";
var ReleaseModal, initialValues;
var init_ReleaseModal = __esm({
  "admin/src/components/ReleaseModal.jsx"() {
    init_timezone();
    init_translate();
    ReleaseModal = ({ open, release, defaultTimezone, onClose, onSubmit }) => {
      const t = useT();
      const zones = useMemo2(timezones, []);
      const [values, setValues] = useState4(() => initialValues(release, defaultTimezone));
      const [errors, setErrors] = useState4({});
      const [submitting, setSubmitting] = useState4(false);
      useEffect4(() => {
        if (open) {
          setValues(initialValues(release, defaultTimezone));
          setErrors({});
        }
      }, [open, release, defaultTimezone]);
      const set = (key) => (value) => setValues((current) => ({ ...current, [key]: value }));
      const submit = async (event) => {
        event.preventDefault();
        const found = {};
        if (values.name.trim() === "") {
          found.name = t("form.error.name", "A release needs a name");
        }
        const scheduledAt = values.scheduled ? zonedToIso(values.when, values.timezone) : null;
        if (values.scheduled && scheduledAt === null) {
          found.when = t("form.error.when", "Pick a date and a time");
        } else if (scheduledAt !== null && Date.parse(scheduledAt) <= Date.now()) {
          found.when = t("form.error.past", "Pick a time in the future");
        }
        setErrors(found);
        if (Object.keys(found).length > 0) {
          return;
        }
        setSubmitting(true);
        const body = {
          name: values.name.trim(),
          mode: values.mode,
          scheduledAt,
          timezone: values.scheduled ? values.timezone : null
        };
        const saved = await onSubmit(body);
        setSubmitting(false);
        if (saved !== void 0) {
          onClose();
        }
      };
      return /* @__PURE__ */ jsx4(Modal2.Root, { open, onOpenChange: (next) => !next && onClose(), children: /* @__PURE__ */ jsx4(Modal2.Content, { children: /* @__PURE__ */ jsxs4("form", { onSubmit: submit, children: [
        /* @__PURE__ */ jsx4(Modal2.Header, { children: /* @__PURE__ */ jsx4(Modal2.Title, { children: release ? t("form.title.edit", "Edit release") : t("form.title.create", "New release") }) }),
        /* @__PURE__ */ jsx4(Modal2.Body, { children: /* @__PURE__ */ jsxs4(Flex3, { direction: "column", alignItems: "stretch", gap: 5, children: [
          /* @__PURE__ */ jsxs4(Field2.Root, { name: "name", error: errors.name, required: true, children: [
            /* @__PURE__ */ jsx4(Field2.Label, { children: t("form.name", "Name") }),
            /* @__PURE__ */ jsx4(TextInput, { value: values.name, onChange: (event) => set("name")(event.target.value) }),
            /* @__PURE__ */ jsx4(Field2.Error, {})
          ] }),
          /* @__PURE__ */ jsx4(Checkbox, { checked: values.scheduled, onCheckedChange: (checked) => set("scheduled")(checked === true), children: t("form.schedule", "Schedule this release") }),
          values.scheduled && /* @__PURE__ */ jsxs4(Flex3, { gap: 4, alignItems: "flex-start", children: [
            /* @__PURE__ */ jsxs4(Field2.Root, { name: "when", error: errors.when, required: true, style: { flex: 1 }, children: [
              /* @__PURE__ */ jsx4(Field2.Label, { children: t("form.when", "Date and time") }),
              /* @__PURE__ */ jsx4(TextInput, { type: "datetime-local", value: values.when, onChange: (event) => set("when")(event.target.value) }),
              /* @__PURE__ */ jsx4(Field2.Error, {})
            ] }),
            /* @__PURE__ */ jsxs4(Field2.Root, { name: "timezone", required: true, style: { flex: 1 }, children: [
              /* @__PURE__ */ jsx4(Field2.Label, { children: t("form.timezone", "Time zone") }),
              /* @__PURE__ */ jsx4(SingleSelect2, { value: values.timezone, onChange: (value) => set("timezone")(String(value)), children: zones.map((zone) => /* @__PURE__ */ jsx4(SingleSelectOption2, { value: zone, children: zone }, zone)) })
            ] })
          ] }),
          /* @__PURE__ */ jsxs4(Field2.Root, { name: "mode", children: [
            /* @__PURE__ */ jsx4(Field2.Label, { children: t("form.mode", "If an entry cannot be published") }),
            /* @__PURE__ */ jsxs4(Radio2.Group, { value: values.mode, onValueChange: set("mode"), children: [
              /* @__PURE__ */ jsx4(Radio2.Item, { value: "all-required", children: t("form.mode.all-required", "Publish nothing: every entry must succeed") }),
              /* @__PURE__ */ jsx4(Radio2.Item, { value: "allow-partial", children: t("form.mode.allow-partial", "Skip that entry and publish the others") })
            ] })
          ] })
        ] }) }),
        /* @__PURE__ */ jsxs4(Modal2.Footer, { children: [
          /* @__PURE__ */ jsx4(Modal2.Close, { children: /* @__PURE__ */ jsx4(Button3, { variant: "tertiary", children: t("form.cancel", "Cancel") }) }),
          /* @__PURE__ */ jsx4(Button3, { type: "submit", loading: submitting, children: release ? t("form.save", "Save") : t("form.create", "Create") })
        ] })
      ] }) }) });
    };
    initialValues = (release, defaultTimezone) => {
      const timezone = release?.timezone ?? defaultTimezone ?? browserTimezone();
      return {
        name: release?.name ?? "",
        scheduled: Boolean(release?.scheduledAt),
        when: isoToZoned(release?.scheduledAt, timezone),
        timezone,
        mode: release?.mode ?? "all-required"
      };
    };
  }
});

// admin/src/components/StatusBadge.jsx
import { Status, Typography as Typography2 } from "@strapi/design-system";
import { jsx as jsx5 } from "react/jsx-runtime";
var STATUS_LABELS, StatusBadge;
var init_StatusBadge = __esm({
  "admin/src/components/StatusBadge.jsx"() {
    init_constants();
    init_translate();
    STATUS_LABELS = {
      empty: "No entries",
      ready: "Ready",
      blocked: "Blocked",
      done: "Done",
      partial: "Partly done",
      failed: "Failed"
    };
    StatusBadge = ({ status }) => {
      const t = useT();
      return /* @__PURE__ */ jsx5(Status, { variant: STATUS_VARIANT[status] ?? "neutral", size: "S", children: /* @__PURE__ */ jsx5(Typography2, { tag: "span", variant: "omega", fontWeight: "bold", children: t(`status.${status}`, STATUS_LABELS[status] ?? status) }) });
    };
  }
});

// admin/src/pages/ReleaseDetailsPage.jsx
import { useCallback as useCallback3, useEffect as useEffect5, useState as useState5 } from "react";
import { useIntl as useIntl4 } from "react-intl";
import { useNavigate as useNavigate2, useParams } from "react-router-dom";
import {
  Box as Box2,
  Button as Button4,
  EmptyStateLayout as EmptyStateLayout2,
  Flex as Flex4,
  IconButton,
  SingleSelect as SingleSelect3,
  SingleSelectOption as SingleSelectOption3,
  Table,
  Tbody,
  Td,
  TextButton as TextButton2,
  Th,
  Thead,
  Tr,
  Typography as Typography3
} from "@strapi/design-system";
import { ArrowClockwise, ArrowLeft, PaperPlane as PaperPlane2, Pencil, Plus, Trash } from "@strapi/icons";
import { Layouts, Page, useRBAC as useRBAC2 } from "@strapi/strapi/admin";
import { jsx as jsx6, jsxs as jsxs5 } from "react/jsx-runtime";
var REASON_LABELS, ReleaseDetailsPage, EntryState, Reason;
var init_ReleaseDetailsPage = __esm({
  "admin/src/pages/ReleaseDetailsPage.jsx"() {
    init_constants();
    init_ConfirmDialog();
    init_ReleaseModal();
    init_StatusBadge();
    init_api();
    init_content_types();
    init_timezone();
    init_translate();
    REASON_LABELS = {
      "validation-error": "Does not pass validation",
      error: "Cannot be published",
      waiting: "Not attempted: another entry failed",
      "server-unavailable": "The server was not available at the scheduled time"
    };
    ReleaseDetailsPage = () => {
      const t = useT();
      const { locale } = useIntl4();
      const { id } = useParams();
      const navigate = useNavigate2();
      const api = useReleasesApi();
      const request = useRequest();
      const contentTypes = useContentTypes();
      const { allowedActions } = useRBAC2({
        create: PERMISSIONS.create,
        update: PERMISSIONS.update,
        delete: PERMISSIONS.delete,
        publish: PERMISSIONS.publish
      });
      const [release, setRelease] = useState5(null);
      const [entries, setEntries] = useState5([]);
      const [missing, setMissing] = useState5(false);
      const [dialog, setDialog] = useState5(null);
      const [busy, setBusy] = useState5(false);
      const load = useCallback3(async () => {
        try {
          const [loaded, loadedEntries] = await Promise.all([api.findOne(id), api.entries(id)]);
          setRelease(loaded);
          setEntries(loadedEntries);
        } catch {
          setMissing(true);
        }
      }, [api, id]);
      useEffect5(() => {
        load();
      }, [load]);
      if (missing) {
        return /* @__PURE__ */ jsx6(Page.Error, {});
      }
      if (release === null) {
        return /* @__PURE__ */ jsx6(Page.Loading, {});
      }
      const pending = PENDING_STATUSES.includes(release.status);
      const canEditEntries = pending && allowedActions.canUpdate;
      const run = async (call, success) => {
        setBusy(true);
        const result = await request(call, success);
        setBusy(false);
        if (result !== void 0) {
          await load();
        }
        return result;
      };
      const publish = () => run(() => api.publish(id), t("notification.published", "Release published")).then(() => setDialog(null));
      const remove = async () => {
        const removed = await request(() => api.remove(id), t("notification.deleted", "Release deleted"));
        if (removed !== void 0) {
          navigate("..", { relative: "path" });
        }
      };
      const fromSkipped = async () => {
        const created = await request(() => api.fromSkipped(id), t("notification.created", "Release created"));
        if (created) {
          navigate(`../${created.id}`, { relative: "path" });
        }
      };
      const summary = release.scheduledAt ? t("details.scheduled", "Scheduled for {date}", { date: formatInZone(release.scheduledAt, release.timezone, locale) }) : t("details.notScheduled", "Not scheduled");
      return /* @__PURE__ */ jsxs5(Page.Main, { children: [
        /* @__PURE__ */ jsx6(Page.Title, { children: release.name }),
        /* @__PURE__ */ jsx6(
          Layouts.Header,
          {
            navigationAction: /* @__PURE__ */ jsx6(TextButton2, { startIcon: /* @__PURE__ */ jsx6(ArrowLeft, {}), onClick: () => navigate("..", { relative: "path" }), children: t("details.back", "Back") }),
            title: release.name,
            subtitle: release.releasedAt ? t("details.released", "Released {date}", { date: formatInZone(release.releasedAt, release.timezone, locale) }) : summary,
            secondaryAction: /* @__PURE__ */ jsx6(StatusBadge, { status: release.status }),
            primaryAction: /* @__PURE__ */ jsxs5(Flex4, { gap: 2, children: [
              pending && /* @__PURE__ */ jsx6(IconButton, { label: t("details.refresh", "Check entries again"), onClick: () => run(() => api.refresh(id)), disabled: busy, children: /* @__PURE__ */ jsx6(ArrowClockwise, {}) }),
              pending && allowedActions.canUpdate && /* @__PURE__ */ jsx6(IconButton, { label: t("details.edit", "Edit"), onClick: () => setDialog("edit"), children: /* @__PURE__ */ jsx6(Pencil, {}) }),
              allowedActions.canDelete && /* @__PURE__ */ jsx6(IconButton, { label: t("details.delete", "Delete"), onClick: () => setDialog("delete"), children: /* @__PURE__ */ jsx6(Trash, {}) }),
              !pending && release.status !== "done" && allowedActions.canCreate && /* @__PURE__ */ jsx6(Button4, { variant: "secondary", startIcon: /* @__PURE__ */ jsx6(Plus, {}), onClick: fromSkipped, children: t("details.fromSkipped", "New release with the skipped entries") }),
              pending && allowedActions.canPublish && /* @__PURE__ */ jsx6(Button4, { startIcon: /* @__PURE__ */ jsx6(PaperPlane2, {}), disabled: release.status !== "ready" || busy, onClick: () => setDialog("publish"), children: t("details.publish", "Publish now") })
            ] })
          }
        ),
        /* @__PURE__ */ jsxs5(Layouts.Content, { children: [
          /* @__PURE__ */ jsxs5(Flex4, { gap: 6, paddingBottom: 4, children: [
            /* @__PURE__ */ jsx6(Typography3, { textColor: "neutral600", children: release.mode === "allow-partial" ? t("details.mode.allow-partial", "An entry that cannot be published is skipped; the others are published.") : t("details.mode.all-required", "Every entry must succeed, or nothing is published.") }),
            /* @__PURE__ */ jsx6(Typography3, { textColor: "neutral600", children: pending ? t("details.counts", "{ready} of {total} entries ready", { ready: release.entries.ready, total: release.entries.total }) : t("details.outcomes", "{published} published, {unpublished} unpublished, {skipped} skipped", {
              published: release.entries.published ?? 0,
              unpublished: release.entries.unpublished ?? 0,
              skipped: release.entries.skipped ?? 0
            }) })
          ] }),
          entries.length === 0 ? /* @__PURE__ */ jsx6(
            EmptyStateLayout2,
            {
              content: t(
                "details.empty",
                'No entries yet. Add entries from the Content Manager, with "Add to release" on an entry or on a selection of entries.'
              )
            }
          ) : /* @__PURE__ */ jsxs5(Table, { colCount: 6, rowCount: entries.length + 1, children: [
            /* @__PURE__ */ jsx6(Thead, { children: /* @__PURE__ */ jsxs5(Tr, { children: [
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: t("details.column.entry", "Entry") }) }),
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: t("details.column.contentType", "Content type") }) }),
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: t("details.column.locale", "Locale") }) }),
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: t("details.column.action", "Action") }) }),
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: pending ? t("details.column.readiness", "Readiness") : t("details.column.outcome", "Outcome") }) }),
              /* @__PURE__ */ jsx6(Th, { children: /* @__PURE__ */ jsx6(Typography3, { variant: "sigma", children: "" }) })
            ] }) }),
            /* @__PURE__ */ jsx6(Tbody, { children: entries.map((entry) => {
              const type = contentTypes[entry.contentType];
              return /* @__PURE__ */ jsxs5(Tr, { children: [
                /* @__PURE__ */ jsx6(Td, { children: entry.document.deleted ? /* @__PURE__ */ jsx6(Typography3, { textColor: "neutral500", children: t("details.deleted", "Deleted entry") }) : /* @__PURE__ */ jsx6(
                  TextButton2,
                  {
                    onClick: () => navigate(editViewPath(entry.contentType, type?.kind, entry.entryDocumentId, entry.locale)),
                    children: entry.document.title || entry.entryDocumentId
                  }
                ) }),
                /* @__PURE__ */ jsx6(Td, { children: /* @__PURE__ */ jsx6(Typography3, { children: type?.displayName ?? entry.contentType }) }),
                /* @__PURE__ */ jsx6(Td, { children: /* @__PURE__ */ jsx6(Typography3, { children: entry.locale ?? "-" }) }),
                /* @__PURE__ */ jsx6(Td, { children: canEditEntries ? /* @__PURE__ */ jsxs5(
                  SingleSelect3,
                  {
                    size: "S",
                    "aria-label": t("details.column.action", "Action"),
                    value: entry.action,
                    onChange: (action) => run(() => api.setEntryAction(id, entry.id, String(action))),
                    children: [
                      /* @__PURE__ */ jsx6(SingleSelectOption3, { value: "publish", children: t("action.publish", "Publish") }),
                      /* @__PURE__ */ jsx6(SingleSelectOption3, { value: "unpublish", children: t("action.unpublish", "Unpublish") })
                    ]
                  }
                ) : /* @__PURE__ */ jsx6(Typography3, { children: entry.action === "unpublish" ? t("action.unpublish", "Unpublish") : t("action.publish", "Publish") }) }),
                /* @__PURE__ */ jsx6(Td, { children: /* @__PURE__ */ jsx6(EntryState, { entry, pending }) }),
                /* @__PURE__ */ jsx6(Td, { children: canEditEntries && /* @__PURE__ */ jsx6(
                  IconButton,
                  {
                    label: t("details.removeEntry", "Remove from release"),
                    variant: "ghost",
                    onClick: () => run(() => api.removeEntry(id, entry.id)),
                    children: /* @__PURE__ */ jsx6(Trash, {})
                  }
                ) })
              ] }, entry.id);
            }) })
          ] })
        ] }),
        /* @__PURE__ */ jsx6(
          ReleaseModal,
          {
            open: dialog === "edit",
            release,
            defaultTimezone: release.timezone,
            onClose: () => setDialog(null),
            onSubmit: (body) => run(() => api.update(id, body), t("notification.saved", "Release saved"))
          }
        ),
        /* @__PURE__ */ jsx6(
          ConfirmDialog,
          {
            open: dialog === "delete",
            title: t("details.delete.title", "Delete this release?"),
            confirmLabel: t("details.delete", "Delete"),
            onConfirm: remove,
            onClose: () => setDialog(null),
            children: t("details.delete.body", "Its entries stay as they are: deleting a release publishes or unpublishes nothing.")
          }
        ),
        /* @__PURE__ */ jsx6(
          ConfirmDialog,
          {
            open: dialog === "publish",
            title: t("details.publish.title", "Publish this release now?"),
            confirmLabel: t("details.publish", "Publish now"),
            variant: "default",
            onConfirm: publish,
            onClose: () => setDialog(null),
            children: t("details.publish.body", "{count} entries will be published or unpublished.", { count: release.entries.total })
          }
        )
      ] });
    };
    EntryState = ({ entry, pending }) => {
      const t = useT();
      if (pending) {
        if (entry.isReady) {
          return /* @__PURE__ */ jsx6(Typography3, { textColor: "success600", children: t("entry.ready", "Ready") });
        }
        return /* @__PURE__ */ jsx6(Reason, { entry });
      }
      if (entry.outcome === "skipped") {
        return /* @__PURE__ */ jsx6(Reason, { entry, prefix: t("entry.skipped", "Skipped") });
      }
      return /* @__PURE__ */ jsx6(Typography3, { textColor: "success600", children: entry.outcome === "unpublished" ? t("entry.unpublished", "Unpublished") : t("entry.published", "Published") });
    };
    Reason = ({ entry, prefix }) => {
      const t = useT();
      const reason = entry.reason ? t(`reason.${entry.reason}`, REASON_LABELS[entry.reason] ?? entry.reason) : t("entry.notReady", "Not ready");
      return /* @__PURE__ */ jsxs5(Box2, { children: [
        /* @__PURE__ */ jsx6(Typography3, { textColor: "danger600", children: prefix ? `${prefix}: ${reason}` : reason }),
        entry.detail && /* @__PURE__ */ jsx6(Typography3, { tag: "p", variant: "pi", textColor: "neutral600", children: entry.detail })
      ] });
    };
  }
});

// admin/src/pages/ReleasesPage.jsx
import { useCallback as useCallback4, useEffect as useEffect6, useState as useState6 } from "react";
import { useIntl as useIntl5 } from "react-intl";
import { useNavigate as useNavigate3 } from "react-router-dom";
import {
  Box as Box3,
  Button as Button5,
  EmptyStateLayout as EmptyStateLayout3,
  Flex as Flex5,
  Tabs,
  Table as Table2,
  Tbody as Tbody2,
  Td as Td2,
  Th as Th2,
  Thead as Thead2,
  Tr as Tr2,
  Typography as Typography4
} from "@strapi/design-system";
import { Plus as Plus2 } from "@strapi/icons";
import { Layouts as Layouts2, Page as Page2, useRBAC as useRBAC3 } from "@strapi/strapi/admin";
import { jsx as jsx7, jsxs as jsxs6 } from "react/jsx-runtime";
var PAGE_SIZE, ReleasesPage;
var init_ReleasesPage = __esm({
  "admin/src/pages/ReleasesPage.jsx"() {
    init_constants();
    init_ReleaseModal();
    init_StatusBadge();
    init_api();
    init_timezone();
    init_translate();
    PAGE_SIZE = 20;
    ReleasesPage = () => {
      const t = useT();
      const { locale } = useIntl5();
      const navigate = useNavigate3();
      const api = useReleasesApi();
      const request = useRequest();
      const { allowedActions } = useRBAC3({ create: PERMISSIONS.create });
      const [tab, setTab] = useState6("pending");
      const [page, setPage] = useState6(1);
      const [result, setResult] = useState6(null);
      const [settings, setSettings] = useState6(null);
      const [creating, setCreating] = useState6(false);
      const load = useCallback4(async () => {
        const sort = tab === "pending" ? "scheduledAt:asc" : "releasedAt:desc";
        const loaded = await request(() => api.list({ status: tab, sort, page, pageSize: PAGE_SIZE }));
        setResult(loaded ?? { data: [], meta: { pagination: { page: 1, pageCount: 1, total: 0 } } });
      }, [api, request, tab, page]);
      useEffect6(() => {
        load();
      }, [load]);
      useEffect6(() => {
        api.settings().then(setSettings, () => setSettings({ defaultTimezone: null }));
      }, [api]);
      const create = async (body) => {
        const created = await request(() => api.create(body), t("notification.created", "Release created"));
        if (created) {
          navigate(String(created.id));
        }
        return created;
      };
      const pagination = result?.meta?.pagination;
      return /* @__PURE__ */ jsxs6(Page2.Main, { children: [
        /* @__PURE__ */ jsx7(Page2.Title, { children: t("plugin.name", "Releases") }),
        /* @__PURE__ */ jsx7(
          Layouts2.Header,
          {
            title: t("plugin.name", "Releases"),
            subtitle: t("list.subtitle", "Publish and unpublish entries together, now or on a schedule"),
            primaryAction: allowedActions.canCreate ? /* @__PURE__ */ jsx7(Button5, { startIcon: /* @__PURE__ */ jsx7(Plus2, {}), onClick: () => setCreating(true), children: t("list.new", "New release") }) : null
          }
        ),
        /* @__PURE__ */ jsxs6(Layouts2.Content, { children: [
          /* @__PURE__ */ jsx7(
            Tabs.Root,
            {
              value: tab,
              onValueChange: (next) => {
                setTab(next);
                setPage(1);
              },
              children: /* @__PURE__ */ jsxs6(Tabs.List, { "aria-label": t("plugin.name", "Releases"), children: [
                /* @__PURE__ */ jsx7(Tabs.Trigger, { value: "pending", children: t("list.tab.pending", "Pending") }),
                /* @__PURE__ */ jsx7(Tabs.Trigger, { value: "released", children: t("list.tab.released", "Released") })
              ] })
            }
          ),
          /* @__PURE__ */ jsxs6(Box3, { paddingTop: 4, children: [
            result === null ? /* @__PURE__ */ jsx7(Page2.Loading, {}) : result.data.length === 0 ? /* @__PURE__ */ jsx7(
              EmptyStateLayout3,
              {
                content: tab === "pending" ? t("list.empty.pending", "No pending release") : t("list.empty.released", "Nothing has been released yet")
              }
            ) : /* @__PURE__ */ jsxs6(Table2, { colCount: 5, rowCount: result.data.length + 1, children: [
              /* @__PURE__ */ jsx7(Thead2, { children: /* @__PURE__ */ jsxs6(Tr2, { children: [
                /* @__PURE__ */ jsx7(Th2, { children: /* @__PURE__ */ jsx7(Typography4, { variant: "sigma", children: t("list.column.name", "Name") }) }),
                /* @__PURE__ */ jsx7(Th2, { children: /* @__PURE__ */ jsx7(Typography4, { variant: "sigma", children: tab === "pending" ? t("list.column.scheduled", "Scheduled") : t("list.column.released", "Released") }) }),
                /* @__PURE__ */ jsx7(Th2, { children: /* @__PURE__ */ jsx7(Typography4, { variant: "sigma", children: t("list.column.entries", "Entries") }) }),
                /* @__PURE__ */ jsx7(Th2, { children: /* @__PURE__ */ jsx7(Typography4, { variant: "sigma", children: t("list.column.mode", "Mode") }) }),
                /* @__PURE__ */ jsx7(Th2, { children: /* @__PURE__ */ jsx7(Typography4, { variant: "sigma", children: t("list.column.status", "Status") }) })
              ] }) }),
              /* @__PURE__ */ jsx7(Tbody2, { children: result.data.map((release) => /* @__PURE__ */ jsxs6(Tr2, { onClick: () => navigate(String(release.id)), style: { cursor: "pointer" }, children: [
                /* @__PURE__ */ jsx7(Td2, { children: /* @__PURE__ */ jsx7(Typography4, { fontWeight: "bold", children: release.name }) }),
                /* @__PURE__ */ jsx7(Td2, { children: /* @__PURE__ */ jsx7(Typography4, { children: tab === "pending" ? formatInZone(release.scheduledAt, release.timezone, locale) ?? t("list.notScheduled", "Not scheduled") : formatInZone(release.releasedAt, release.timezone, locale) }) }),
                /* @__PURE__ */ jsx7(Td2, { children: /* @__PURE__ */ jsx7(Typography4, { children: release.entries.total }) }),
                /* @__PURE__ */ jsx7(Td2, { children: /* @__PURE__ */ jsx7(Typography4, { children: release.mode === "allow-partial" ? t("mode.allow-partial", "Partial allowed") : t("mode.all-required", "All or nothing") }) }),
                /* @__PURE__ */ jsx7(Td2, { children: /* @__PURE__ */ jsx7(StatusBadge, { status: release.status }) })
              ] }, release.id)) })
            ] }),
            pagination && pagination.pageCount > 1 && /* @__PURE__ */ jsxs6(Flex5, { justifyContent: "flex-end", gap: 2, paddingTop: 4, children: [
              /* @__PURE__ */ jsx7(Button5, { variant: "tertiary", disabled: page <= 1, onClick: () => setPage(page - 1), children: t("list.previous", "Previous") }),
              /* @__PURE__ */ jsx7(Typography4, { children: t("list.page", "Page {page} of {pageCount}", { page, pageCount: pagination.pageCount }) }),
              /* @__PURE__ */ jsx7(Button5, { variant: "tertiary", disabled: page >= pagination.pageCount, onClick: () => setPage(page + 1), children: t("list.next", "Next") })
            ] })
          ] })
        ] }),
        /* @__PURE__ */ jsx7(
          ReleaseModal,
          {
            open: creating,
            release: null,
            defaultTimezone: settings?.defaultTimezone,
            onClose: () => setCreating(false),
            onSubmit: create
          }
        )
      ] });
    };
  }
});

// admin/src/pages/App.jsx
var App_exports = {};
__export(App_exports, {
  default: () => App_default
});
import { Route, Routes } from "react-router-dom";
import { Page as Page3 } from "@strapi/strapi/admin";
import { jsx as jsx8, jsxs as jsxs7 } from "react/jsx-runtime";
var App, App_default;
var init_App = __esm({
  "admin/src/pages/App.jsx"() {
    init_constants();
    init_ReleaseDetailsPage();
    init_ReleasesPage();
    App = () => /* @__PURE__ */ jsx8(Page3.Protect, { permissions: PERMISSIONS.read, children: /* @__PURE__ */ jsxs7(Routes, { children: [
      /* @__PURE__ */ jsx8(Route, { index: true, element: /* @__PURE__ */ jsx8(ReleasesPage, {}) }),
      /* @__PURE__ */ jsx8(Route, { path: ":id", element: /* @__PURE__ */ jsx8(ReleaseDetailsPage, {}) })
    ] }) });
    App_default = App;
  }
});

// admin/src/pages/SettingsPage.jsx
var SettingsPage_exports = {};
__export(SettingsPage_exports, {
  SettingsPage: () => SettingsPage,
  default: () => SettingsPage_default
});
import { useEffect as useEffect7, useMemo as useMemo3, useState as useState7 } from "react";
import { Box as Box4, Button as Button6, Field as Field3, Flex as Flex6, SingleSelect as SingleSelect4, SingleSelectOption as SingleSelectOption4, Typography as Typography5 } from "@strapi/design-system";
import { Check } from "@strapi/icons";
import { Layouts as Layouts3, Page as Page4, useRBAC as useRBAC4 } from "@strapi/strapi/admin";
import { jsx as jsx9, jsxs as jsxs8 } from "react/jsx-runtime";
var NONE, SettingsPage, SettingsPage_default;
var init_SettingsPage = __esm({
  "admin/src/pages/SettingsPage.jsx"() {
    init_constants();
    init_api();
    init_timezone();
    init_translate();
    NONE = "";
    SettingsPage = () => {
      const t = useT();
      const api = useReleasesApi();
      const request = useRequest();
      const zones = useMemo3(timezones, []);
      const { allowedActions } = useRBAC4({ update: PERMISSIONS.settingsUpdate });
      const [timezone, setTimezone] = useState7(null);
      const [saving, setSaving] = useState7(false);
      useEffect7(() => {
        request(() => api.settings()).then((settings) => setTimezone(settings?.defaultTimezone ?? NONE));
      }, [api, request]);
      if (timezone === null) {
        return /* @__PURE__ */ jsx9(Page4.Loading, {});
      }
      const save = async (event) => {
        event.preventDefault();
        setSaving(true);
        await request(
          () => api.saveSettings({ defaultTimezone: timezone === NONE ? null : timezone }),
          t("notification.settingsSaved", "Settings saved")
        );
        setSaving(false);
      };
      return /* @__PURE__ */ jsxs8(Page4.Main, { children: [
        /* @__PURE__ */ jsx9(Page4.Title, { children: t("settings.title", "Releases") }),
        /* @__PURE__ */ jsxs8("form", { onSubmit: save, children: [
          /* @__PURE__ */ jsx9(
            Layouts3.Header,
            {
              title: t("settings.title", "Releases"),
              subtitle: t("settings.subtitle", "Defaults for new releases"),
              primaryAction: allowedActions.canUpdate ? /* @__PURE__ */ jsx9(Button6, { type: "submit", startIcon: /* @__PURE__ */ jsx9(Check, {}), loading: saving, children: t("form.save", "Save") }) : null
            }
          ),
          /* @__PURE__ */ jsx9(Layouts3.Content, { children: /* @__PURE__ */ jsx9(Box4, { background: "neutral0", padding: 6, shadow: "filterShadow", hasRadius: true, children: /* @__PURE__ */ jsxs8(Flex6, { direction: "column", alignItems: "stretch", gap: 4, children: [
            /* @__PURE__ */ jsx9(Typography5, { variant: "delta", tag: "h2", children: t("settings.scheduling", "Scheduling") }),
            /* @__PURE__ */ jsxs8(
              Field3.Root,
              {
                name: "defaultTimezone",
                hint: t("settings.timezone.hint", "When unset, a new release starts in the browser's time zone."),
                style: { maxWidth: 400 },
                children: [
                  /* @__PURE__ */ jsx9(Field3.Label, { children: t("settings.timezone", "Default time zone") }),
                  /* @__PURE__ */ jsxs8(SingleSelect4, { value: timezone, disabled: !allowedActions.canUpdate, onChange: (value) => setTimezone(String(value)), children: [
                    /* @__PURE__ */ jsx9(SingleSelectOption4, { value: NONE, children: t("settings.timezone.none", "None") }),
                    zones.map((zone) => /* @__PURE__ */ jsx9(SingleSelectOption4, { value: zone, children: zone }, zone))
                  ] }),
                  /* @__PURE__ */ jsx9(Field3.Hint, {})
                ]
              }
            )
          ] }) }) })
        ] })
      ] });
    };
    SettingsPage_default = SettingsPage;
  }
});

// admin/src/index.jsx
init_constants();
import { PaperPlane as PaperPlane3 } from "@strapi/icons";

// admin/src/content-manager.jsx
init_constants();
import { useCallback as useCallback2, useEffect as useEffect3, useState as useState3 } from "react";
import { useIntl as useIntl3 } from "react-intl";
import { useNavigate } from "react-router-dom";
import { Box, Flex as Flex2, TextButton, Typography } from "@strapi/design-system";
import { PaperPlane } from "@strapi/icons";
import { useRBAC } from "@strapi/strapi/admin";

// admin/src/components/AddToRelease.jsx
init_api();
init_timezone();
init_translate();
import { useEffect, useState } from "react";
import { useIntl as useIntl2 } from "react-intl";
import { Button, EmptyStateLayout, Field, Flex, Loader, Modal, Radio, SingleSelect, SingleSelectOption } from "@strapi/design-system";
import { Fragment, jsx, jsxs } from "react/jsx-runtime";
var AddToRelease = ({ documents, contentType, onClose, onAdded }) => {
  const t = useT();
  const { locale } = useIntl2();
  const api = useReleasesApi();
  const request = useRequest();
  const [releases, setReleases] = useState(null);
  const [releaseId, setReleaseId] = useState(null);
  const [action, setAction] = useState("publish");
  const [saving, setSaving] = useState(false);
  useEffect(() => {
    request(() => api.list({ status: "pending", sort: "scheduledAt:asc", pageSize: 100 })).then((result) => {
      const pending = result?.data ?? [];
      setReleases(pending);
      setReleaseId(pending[0] ? String(pending[0].id) : null);
    });
  }, [api, request]);
  const add = async () => {
    setSaving(true);
    const entries = documents.map((document) => ({
      contentType,
      entryDocumentId: document.documentId,
      locale: document.locale ?? null,
      action
    }));
    const added = await request(
      () => api.addEntries(releaseId, entries),
      t("notification.added", "{count, plural, one {Entry added} other {# entries added}} to the release", { count: entries.length })
    );
    setSaving(false);
    if (added !== void 0) {
      onAdded?.();
      onClose();
    }
  };
  return /* @__PURE__ */ jsxs(Fragment, { children: [
    /* @__PURE__ */ jsx(Modal.Body, { children: releases === null ? /* @__PURE__ */ jsx(Flex, { justifyContent: "center", children: /* @__PURE__ */ jsx(Loader, { small: true }) }) : releases.length === 0 ? /* @__PURE__ */ jsx(EmptyStateLayout, { content: t("add.none", "There is no pending release. Create one on the Releases page first.") }) : /* @__PURE__ */ jsxs(Flex, { direction: "column", alignItems: "stretch", gap: 5, children: [
      /* @__PURE__ */ jsxs(Field.Root, { name: "release", required: true, children: [
        /* @__PURE__ */ jsx(Field.Label, { children: t("add.release", "Release") }),
        /* @__PURE__ */ jsx(SingleSelect, { value: releaseId, onChange: (value) => setReleaseId(String(value)), children: releases.map((release) => /* @__PURE__ */ jsx(SingleSelectOption, { value: String(release.id), children: release.scheduledAt ? `${release.name} (${formatInZone(release.scheduledAt, release.timezone, locale)})` : release.name }, release.id)) })
      ] }),
      /* @__PURE__ */ jsxs(Field.Root, { name: "action", children: [
        /* @__PURE__ */ jsx(Field.Label, { children: t("add.action", "When the release goes out") }),
        /* @__PURE__ */ jsxs(Radio.Group, { value: action, onValueChange: setAction, children: [
          /* @__PURE__ */ jsx(Radio.Item, { value: "publish", children: t("add.publish", "Publish") }),
          /* @__PURE__ */ jsx(Radio.Item, { value: "unpublish", children: t("add.unpublish", "Unpublish") })
        ] })
      ] })
    ] }) }),
    /* @__PURE__ */ jsxs(Modal.Footer, { children: [
      /* @__PURE__ */ jsx(Button, { variant: "tertiary", onClick: onClose, children: t("form.cancel", "Cancel") }),
      /* @__PURE__ */ jsx(Button, { onClick: add, loading: saving, disabled: !releaseId, children: t("add.submit", "Add") })
    ] })
  ] });
};

// admin/src/content-manager.jsx
init_api();
init_content_types();
init_timezone();
init_translate();
import { jsx as jsx2, jsxs as jsxs2 } from "react/jsx-runtime";
var useCanAddEntries = (model) => {
  const { allowedActions } = useRBAC({ update: PERMISSIONS.update });
  const types = useContentTypes();
  return allowedActions.canUpdate && types[model]?.draftAndPublish === true;
};
var AddToReleaseAction = ({ model, documentId, document }) => {
  const { formatMessage } = useIntl3();
  const allowed = useCanAddEntries(model);
  if (!allowed || !documentId) {
    return null;
  }
  return {
    label: formatMessage({ id: translationId("add.label"), defaultMessage: "Add to release" }),
    icon: /* @__PURE__ */ jsx2(PaperPlane, {}),
    position: ["panel", "table-row"],
    dialog: {
      type: "modal",
      title: formatMessage({ id: translationId("add.title"), defaultMessage: "Add to release" }),
      content: ({ onClose }) => /* @__PURE__ */ jsx2(
        AddToRelease,
        {
          contentType: model,
          documents: [{ documentId, locale: document?.locale ?? null }],
          onClose,
          onAdded: () => window.dispatchEvent(new Event(RELEASES_CHANGED))
        }
      )
    }
  };
};
var AddToReleaseBulkAction = ({ model, documents }) => {
  const { formatMessage } = useIntl3();
  const allowed = useCanAddEntries(model);
  if (!allowed || documents.length === 0) {
    return null;
  }
  return {
    label: formatMessage({ id: translationId("add.label"), defaultMessage: "Add to release" }),
    variant: "tertiary",
    dialog: {
      type: "modal",
      title: formatMessage({ id: translationId("add.title"), defaultMessage: "Add to release" }),
      content: ({ onClose }) => /* @__PURE__ */ jsx2(
        AddToRelease,
        {
          contentType: model,
          documents: documents.map((document) => ({ documentId: document.documentId, locale: document.locale ?? null })),
          onClose
        }
      )
    }
  };
};
var RELEASES_CHANGED = `${PLUGIN_ID}:changed`;
var ReleasesPanel = ({ model, documentId, document }) => {
  const { formatMessage, locale } = useIntl3();
  const navigate = useNavigate();
  const api = useReleasesApi();
  const { allowedActions } = useRBAC({ read: PERMISSIONS.read });
  const types = useContentTypes();
  const [rows, setRows] = useState3([]);
  const documentLocale = document?.locale ?? null;
  const visible = allowedActions.canRead && Boolean(documentId) && types[model]?.draftAndPublish === true;
  const load = useCallback2(() => {
    if (!visible) {
      return;
    }
    const params = { contentType: model, entryDocumentId: documentId };
    if (documentLocale) {
      params.locale = documentLocale;
    }
    api.ofDocument(params).then(setRows, () => setRows([]));
  }, [api, model, documentId, documentLocale, visible]);
  useEffect3(() => {
    load();
    window.addEventListener(RELEASES_CHANGED, load);
    return () => window.removeEventListener(RELEASES_CHANGED, load);
  }, [load]);
  if (!visible || rows.length === 0) {
    return null;
  }
  return {
    title: formatMessage({ id: translationId("panel.title"), defaultMessage: "Releases" }),
    content: /* @__PURE__ */ jsx2(Flex2, { direction: "column", alignItems: "stretch", gap: 3, width: "100%", children: rows.map(({ release, entry }) => /* @__PURE__ */ jsxs2(Box, { children: [
      /* @__PURE__ */ jsx2(TextButton, { onClick: () => navigate(`/plugins/${PLUGIN_ID}/${release.id}`), children: release.name }),
      /* @__PURE__ */ jsxs2(Typography, { tag: "p", variant: "pi", textColor: "neutral600", children: [
        entry.action === "unpublish" ? formatMessage({ id: translationId("panel.unpublish"), defaultMessage: "Unpublishes this entry" }) : formatMessage({ id: translationId("panel.publish"), defaultMessage: "Publishes this entry" }),
        release.scheduledAt ? `, ${formatInZone(release.scheduledAt, release.timezone, locale)}` : ""
      ] })
    ] }, entry.id)) })
  };
};
var extendContentManager = (app) => {
  const contentManager = app.getPlugin("content-manager");
  if (!contentManager?.apis) {
    return;
  }
  contentManager.apis.addDocumentAction((actions) => {
    const index = actions.findIndex((action) => action.type === "unpublish");
    const next = [...actions];
    next.splice(index === -1 ? next.length : index + 1, 0, AddToReleaseAction);
    return next;
  });
  contentManager.apis.addBulkAction((actions) => [...actions, AddToReleaseBulkAction]);
  contentManager.apis.addEditViewSidePanel((panels) => [...panels, ReleasesPanel]);
};

// admin/src/index.jsx
init_translate();
var index_default = {
  register(app) {
    app.addMenuLink({
      to: `plugins/${PLUGIN_ID}`,
      icon: PaperPlane3,
      intlLabel: { id: translationId("plugin.name"), defaultMessage: "Releases" },
      permissions: PERMISSIONS.read,
      position: 2,
      Component: () => Promise.resolve().then(() => (init_App(), App_exports))
    });
    app.addSettingsLink("global", {
      id: PLUGIN_ID,
      to: PLUGIN_ID,
      intlLabel: { id: translationId("settings.title"), defaultMessage: "Releases" },
      permissions: PERMISSIONS.settingsRead,
      Component: () => Promise.resolve().then(() => (init_SettingsPage(), SettingsPage_exports))
    });
    app.registerPlugin({ id: PLUGIN_ID, name: PLUGIN_ID });
  },
  bootstrap(app) {
    extendContentManager(app);
  }
};
export {
  index_default as default
};
