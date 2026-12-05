/* Last page of the «Connect with my Info Coche account» popup.
 * Tells the admin page that opened it how it went and closes; if there is no
 * opener (the popup was blocked and the flow ran in the same tab), goes back. */
(function () {
	var d = window.InfococheInformesConnect || {};
	if (window.opener && !window.opener.closed) {
		try { window.opener.postMessage(d.result, d.origin); } catch (e) {}
		window.close();
	} else if (d.back) {
		location.href = d.back;
	}
})();
