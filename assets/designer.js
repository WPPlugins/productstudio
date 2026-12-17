(function () {
  var root = document.querySelector("[data-productstudio-designer]");
  var config = window.productstudioDesigner || {};
  if (!root || !config.embedUrl) {
    return;
  }

  var appOrigin = originOf(config.embedUrl || config.appUrl);
  root.style.cssText = "display:block;width:100%;max-width:100%;min-width:0;box-sizing:border-box;height:auto;overflow:visible;";
  var frame = document.createElement("iframe");
  frame.className = "productstudio-designer-frame";
  frame.title = "Design this product";
  frame.src = config.embedUrl;
  frame.setAttribute("loading", "lazy");
  frame.setAttribute("scrolling", "no");
  frame.setAttribute("referrerpolicy", "strict-origin-when-cross-origin");
  frame.style.cssText = "width:100%;max-width:100%;min-width:0;box-sizing:border-box;border:0;display:block;height:auto;min-height:32rem;overflow:hidden;";
  root.appendChild(frame);
  if ((root.getAttribute("data-display-mode") || config.displayMode || "fullscreen") !== "inline") {
    openFullscreen(root, frame);
  }

  window.addEventListener("message", function (event) {
    var data = event.data || {};
    if (data.type === "red-panda-designer-ready") {
      if (!appOrigin || event.origin === appOrigin) sendCredit(event.source, event.origin);
      return;
    }
    if (data.type === "productstudio:resize" || data.type === "red-panda-designer-height") {
      if (event.source && frame.contentWindow && event.source !== frame.contentWindow) {
        return;
      }
      resizeFrame(data.height);
      return;
    }
    if (data.type !== "productstudio:cart-add") {
      return;
    }
    if (appOrigin && event.origin !== appOrigin) {
      return;
    }
    var items = data.items || [];
    var source = event.source;
    var chain = Promise.resolve();
    items.forEach(function (item) {
      chain = chain.then(function () {
        return postItem(cartPayload(item));
      });
    });
    chain.then(function () {
      reply(source, event.origin, { type: "productstudio:cart-result", ok: true, itemCount: items.length });
    }).catch(function () {
      reply(source, event.origin, { type: "productstudio:cart-result", ok: false, error: "WooCommerce did not add this design." });
    });
  });

  function lockPage() {
    if (!document.getElementById("productstudio-scroll-lock-style")) {
      var style = document.createElement("style");
      style.id = "productstudio-scroll-lock-style";
      style.textContent = "html.productstudio-scroll-lock,html.productstudio-scroll-lock body{overflow:hidden !important;height:100% !important;overscroll-behavior:none;}";
      if (document.head) document.head.appendChild(style);
    }
    document.documentElement.classList.add("productstudio-scroll-lock");
    document.body.classList.add("productstudio-scroll-lock");
    document.documentElement.style.overflow = "hidden";
    document.body.style.overflow = "hidden";
  }

  function unlockPage() {
    document.documentElement.classList.remove("productstudio-scroll-lock");
    document.body.classList.remove("productstudio-scroll-lock");
    document.documentElement.style.overflow = "";
    document.body.style.overflow = "";
  }

  function openFullscreen(host, frame) {
    var overlay = document.createElement("div");
    overlay.setAttribute("data-productstudio-fullscreen", "1");
    overlay.style.cssText = "position:fixed;inset:0;width:100vw;height:100vh;height:100dvh;z-index:2147483646;background:#fff;display:flex;flex-direction:column;box-sizing:border-box;padding-top:env(safe-area-inset-top);padding-bottom:env(safe-area-inset-bottom);";
    var bar = document.createElement("div");
    bar.style.cssText = "height:48px;display:flex;align-items:center;gap:12px;padding:0 12px;border-bottom:1px solid rgba(0,0,0,.12);flex:none;";
    var back = document.createElement("button");
    back.type = "button";
    back.textContent = "← Back";
    var title = document.createElement("div");
    title.style.cssText = "flex:1;min-width:0;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;";
    title.textContent = host.getAttribute("data-product-title") || config.productTitle || "";
    var cart = document.createElement("a");
    cart.textContent = "Cart";
    cart.href = host.getAttribute("data-cart-url") || config.cartUrl || "/cart";
    bar.appendChild(back);
    bar.appendChild(title);
    bar.appendChild(cart);
    var main = document.createElement("div");
    main.style.cssText = "flex:1;min-height:0;width:100%;overflow:hidden;";
    main.setAttribute("data-productstudio-fullscreen-main", "1");
    frame.setAttribute("scrolling", "auto");
    frame.style.width = "100%";
    frame.style.height = "100%";
    frame.style.minHeight = "0";
    frame.style.border = "0";
    main.appendChild(frame);
    overlay.appendChild(bar);
    overlay.appendChild(main);
    document.body.appendChild(overlay);
    lockPage();
    useDeviceViewport();
    watchFullscreen(overlay, frame);
    var reopen = document.querySelector("[data-productstudio-open]");
    if (!reopen && host.parentNode) {
      reopen = document.createElement("button");
      reopen.type = "button";
      reopen.setAttribute("data-productstudio-open", "1");
      reopen.textContent = "Open customizer";
      host.parentNode.insertBefore(reopen, host.nextSibling);
    }
    function closeOverlay() {
      overlay.style.setProperty("display", "none", "important");
      overlay.hidden = true;
      restoreViewport();
      unlockPage();
    }
    function openOverlay() {
      overlay.style.setProperty("display", "flex", "important");
      overlay.style.setProperty("z-index", "2147483646", "important");
      overlay.hidden = false;
      lockPage();
      useDeviceViewport();
      fitFullscreen(overlay, frame);
    }
    back.addEventListener("click", function () {
      var ref = document.referrer || "";
      try {
        if (ref && new URL(ref).origin === window.location.origin) {
          history.back();
          return;
        }
      } catch (error) {}
      closeOverlay();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && overlay.style.display !== "none") closeOverlay();
    });
    if (reopen) reopen.addEventListener("click", openOverlay);
  }

  function sendCredit(source, origin) {
    if (config.showCredit !== "yes" || !source || !source.postMessage) return;
    source.postMessage({ type: "productstudio:credit", show: true }, origin || appOrigin || "*");
  }

  function fitFullscreen(overlay, designerFrame) {
    if (!overlay || overlay.style.display === "none") return;
    var view = window.visualViewport;
    var height = view && view.height > 200 ? view.height : window.innerHeight;
    if (!(height > 200)) return;
    var offsetTop = view && view.offsetTop > 0 ? view.offsetTop : 0;
    overlay.style.top = Math.round(offsetTop) + "px";
    overlay.style.bottom = "auto";
    overlay.style.height = Math.round(height) + "px";
    overlay.style.maxHeight = Math.round(height) + "px";
    var main = overlay.querySelector("[data-productstudio-fullscreen-main]");
    var available = main && main.clientHeight > 200 ? main.clientHeight : Math.max(200, Math.round(height) - 48);
    designerFrame.style.width = "100%";
    designerFrame.style.height = Math.round(available) + "px";
    designerFrame.style.minHeight = "0";
    designerFrame.style.maxHeight = Math.round(available) + "px";
    designerFrame.style.border = "0";
  }

  function watchFullscreen(overlay, designerFrame) {
    if (overlay._fit) return;
    overlay._fit = true;
    var run = function () { fitFullscreen(overlay, designerFrame); };
    window.addEventListener("resize", run);
    if (window.visualViewport) {
      window.visualViewport.addEventListener("resize", run);
      window.visualViewport.addEventListener("scroll", run);
    }
    run();
  }

  var DEVICE_VIEWPORT = "width=device-width, initial-scale=1";

  function viewportMeta() {
    return document.querySelector('meta[name="viewport"]');
  }

  function forceDeviceViewport() {
    var meta = viewportMeta();
    if (!meta && document.head) {
      meta = document.createElement("meta");
      meta.setAttribute("name", "viewport");
      document.head.appendChild(meta);
      window.__productstudioViewportCreated = true;
    }
    if (!meta) return;
    if (meta.getAttribute("content") !== DEVICE_VIEWPORT) meta.setAttribute("content", DEVICE_VIEWPORT);
  }

  function useDeviceViewport() {
    if (!window.__productstudioViewportHeld) {
      var meta = viewportMeta();
      window.__productstudioViewportOriginal = meta ? String(meta.getAttribute("content") || "") : null;
      window.__productstudioViewportHeld = true;
    }
    forceDeviceViewport();
    if (window.__productstudioViewportWatch) return;
    window.__productstudioViewportWatch = true;
    var meta = viewportMeta();
    if (meta && typeof MutationObserver === "function") {
      new MutationObserver(function () {
        if (window.__productstudioViewportHeld) forceDeviceViewport();
      }).observe(meta, { attributes: true, attributeFilter: ["content"] });
    }
    if (typeof setInterval === "function") {
      window.__productstudioViewportTimer = setInterval(function () {
        if (!window.__productstudioViewportHeld) return;
        var node = viewportMeta();
        if (node && node.getAttribute("content") !== DEVICE_VIEWPORT) forceDeviceViewport();
        var overlay = document.querySelector("[data-productstudio-fullscreen]");
        var designerFrame = overlay && overlay.querySelector("iframe");
        if (overlay && designerFrame && overlay.style.display !== "none") fitFullscreen(overlay, designerFrame);
      }, 250);
    }
  }

  function restoreViewport() {
    if (!window.__productstudioViewportHeld) return;
    window.__productstudioViewportHeld = false;
    if (window.__productstudioViewportTimer && typeof clearInterval === "function") {
      clearInterval(window.__productstudioViewportTimer);
      window.__productstudioViewportTimer = 0;
    }
    var meta = viewportMeta();
    if (!meta) return;
    if (window.__productstudioViewportCreated && meta.parentNode) {
      meta.parentNode.removeChild(meta);
      window.__productstudioViewportCreated = false;
      return;
    }
    if (window.__productstudioViewportOriginal != null) meta.setAttribute("content", window.__productstudioViewportOriginal);
  }

  function resizeFrame(height) {
    var overlay = document.querySelector("[data-productstudio-fullscreen]");
    if (overlay && overlay.style.display !== "none") {
      fitFullscreen(overlay, frame);
      return;
    }
    var value = Number(height);
    if (!isFinite(value)) return;
    var next = Math.round(value);
    if (next < 480) next = 480;
    if (next > 2400) next = 2400;
    frame.style.height = next + "px";
    frame.style.minHeight = next + "px";
    frame.style.maxHeight = "none";
    frame.style.overflow = "hidden";
    root.style.height = "auto";
    root.style.overflow = "visible";
  }

  function reply(source, origin, message) {
    if (source && source.postMessage) source.postMessage(message, origin || "*");
  }

  function originOf(url) {
    var match = String(url || "").match(/^(https?:\/\/[^/]+)/i);
    return match ? match[1] : "";
  }

  function prop(item, key) {
    return item.properties && item.properties[key] ? String(item.properties[key]) : "";
  }

  function cartPayload(item) {
    var cents = prop(item, "_productstudio_unit_cents");
    var data = {
      id: Number(item.id),
      quantity: item.quantity,
      variation: item.size ? [{ attribute: "Size", value: item.size }] : [],
    };
    if (cents) {
      data.productstudio_unit_price_cents = String(Math.round(Number(cents)));
      data.productstudio_unit_price = (Number(cents) / 100).toFixed(2);
    }
    var designId = prop(item, "_productstudio_design_id") || prop(item, "_Design ID");
    var proof = prop(item, "_productstudio_proof_url") || prop(item, "_Proof");
    var signature = prop(item, "_productstudio_price_signature");
    var expires = prop(item, "_productstudio_price_expires");
    var storeKey = prop(item, "_productstudio_store_key");
    var productId = prop(item, "_productstudio_product_id");
    if (designId) data.productstudio_design_id = designId;
    if (proof) data.productstudio_proof_url = proof;
    if (signature) data.productstudio_price_signature = signature;
    if (expires) data.productstudio_price_expires = expires;
    if (storeKey) data.productstudio_store_key = storeKey;
    if (productId) data.productstudio_product_id = productId;
    var details = sanitizeDetails(item.details);
    if (details.length) data.productstudio_details = details;
    return data;
  }

  function sanitizeDetails(value) {
    if (!Array.isArray(value)) return [];
    var out = [];
    var i;
    for (i = 0; i < value.length && out.length < 12; i++) {
      var row = value[i] || {};
      var key = String(row.key || "").replace(/^\s+|\s+$/g, "").slice(0, 40);
      var text = String(row.value || "").replace(/^\s+|\s+$/g, "").slice(0, 180);
      if (!key || !text || key.charAt(0) === "_" || key.toLowerCase() === "size") continue;
      out.push({ key: key, value: text });
    }
    return out;
  }

  function postItem(data) {
    if (window.wc && window.wc.storeApiFetch) {
      return window.wc.storeApiFetch({
        path: "/wc/store/v1/cart/add-item",
        method: "POST",
        data: data,
      });
    }
    var rootUrl = String(config.storeApiRoot || "/wp-json/wc/store/v1/").replace(/\/?$/, "/");
    return fetch(rootUrl + "cart/add-item", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Nonce: String(config.storeApiNonce || ""),
      },
      body: JSON.stringify(data),
    }).then(function (response) {
      if (!response.ok) {
        throw new Error("cart");
      }
      return response.json();
    });
  }
})();
