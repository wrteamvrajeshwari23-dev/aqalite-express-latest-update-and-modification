"use strict";
(self["webpackChunk"] = self["webpackChunk"] || []).push([["resources_js_utils_imageCrop_js"],{

/***/ "./node_modules/css-loader/dist/cjs.js??clonedRuleSet-9.use[1]!./node_modules/postcss-loader/dist/cjs.js??clonedRuleSet-9.use[2]!./resources/js/utils/imageCrop.css":
/*!**************************************************************************************************************************************************************************!*\
  !*** ./node_modules/css-loader/dist/cjs.js??clonedRuleSet-9.use[1]!./node_modules/postcss-loader/dist/cjs.js??clonedRuleSet-9.use[2]!./resources/js/utils/imageCrop.css ***!
  \**************************************************************************************************************************************************************************/
/***/ ((module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _node_modules_css_loader_dist_runtime_api_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../../../node_modules/css-loader/dist/runtime/api.js */ "./node_modules/css-loader/dist/runtime/api.js");
/* harmony import */ var _node_modules_css_loader_dist_runtime_api_js__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_node_modules_css_loader_dist_runtime_api_js__WEBPACK_IMPORTED_MODULE_0__);
// Imports

var ___CSS_LOADER_EXPORT___ = _node_modules_css_loader_dist_runtime_api_js__WEBPACK_IMPORTED_MODULE_0___default()(function(i){return i[1]});
// Module
___CSS_LOADER_EXPORT___.push([module.id, "/* Crop popup (utils/imageCrop.js) */\n.img-crop {\n    height: min(55vh, 400px);\n    direction: ltr; /* the crop tool positions itself from the left */\n}\n.img-crop img {\n    display: block;\n    max-width: 100%;\n}\n.img-crop__hint {\n    margin: 12px 0 0;\n    font-size: 13px;\n    color: var(--ui-text-muted);\n}\n.img-crop .cropper-view-box {\n    outline-color: var(--theme-primary-500);\n}\n.img-crop .cropper-point,\n.img-crop .cropper-line {\n    background-color: var(--theme-primary-500);\n}\n", ""]);
// Exports
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (___CSS_LOADER_EXPORT___);


/***/ }),

/***/ "./resources/js/utils/imageCrop.css":
/*!******************************************!*\
  !*** ./resources/js/utils/imageCrop.css ***!
  \******************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _node_modules_style_loader_dist_runtime_injectStylesIntoStyleTag_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! !../../../node_modules/style-loader/dist/runtime/injectStylesIntoStyleTag.js */ "./node_modules/style-loader/dist/runtime/injectStylesIntoStyleTag.js");
/* harmony import */ var _node_modules_style_loader_dist_runtime_injectStylesIntoStyleTag_js__WEBPACK_IMPORTED_MODULE_0___default = /*#__PURE__*/__webpack_require__.n(_node_modules_style_loader_dist_runtime_injectStylesIntoStyleTag_js__WEBPACK_IMPORTED_MODULE_0__);
/* harmony import */ var _node_modules_css_loader_dist_cjs_js_clonedRuleSet_9_use_1_node_modules_postcss_loader_dist_cjs_js_clonedRuleSet_9_use_2_imageCrop_css__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! !!../../../node_modules/css-loader/dist/cjs.js??clonedRuleSet-9.use[1]!../../../node_modules/postcss-loader/dist/cjs.js??clonedRuleSet-9.use[2]!./imageCrop.css */ "./node_modules/css-loader/dist/cjs.js??clonedRuleSet-9.use[1]!./node_modules/postcss-loader/dist/cjs.js??clonedRuleSet-9.use[2]!./resources/js/utils/imageCrop.css");

            

var options = {};

options.insert = "head";
options.singleton = false;

var update = _node_modules_style_loader_dist_runtime_injectStylesIntoStyleTag_js__WEBPACK_IMPORTED_MODULE_0___default()(_node_modules_css_loader_dist_cjs_js_clonedRuleSet_9_use_1_node_modules_postcss_loader_dist_cjs_js_clonedRuleSet_9_use_2_imageCrop_css__WEBPACK_IMPORTED_MODULE_1__["default"], options);



/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (_node_modules_css_loader_dist_cjs_js_clonedRuleSet_9_use_1_node_modules_postcss_loader_dist_cjs_js_clonedRuleSet_9_use_2_imageCrop_css__WEBPACK_IMPORTED_MODULE_1__["default"].locals || {});

/***/ }),

/***/ "./resources/js/utils/imageCrop.js":
/*!*****************************************!*\
  !*** ./resources/js/utils/imageCrop.js ***!
  \*****************************************/
/***/ ((__unused_webpack___webpack_module__, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   cropFiles: () => (/* binding */ cropFiles)
/* harmony export */ });
/* harmony import */ var _babel_runtime_regenerator__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @babel/runtime/regenerator */ "./node_modules/@babel/runtime/regenerator/index.js");
Object(function webpackMissingModule() { var e = new Error("Cannot find module 'cropperjs'"); e.code = 'MODULE_NOT_FOUND'; throw e; }());
Object(function webpackMissingModule() { var e = new Error("Cannot find module 'cropperjs/dist/cropper.css'"); e.code = 'MODULE_NOT_FOUND'; throw e; }());
/* harmony import */ var _imageCrop_css__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./imageCrop.css */ "./resources/js/utils/imageCrop.css");
function _createForOfIteratorHelper(o, allowArrayLike) { var it = typeof Symbol !== "undefined" && o[Symbol.iterator] || o["@@iterator"]; if (!it) { if (Array.isArray(o) || (it = _unsupportedIterableToArray(o)) || allowArrayLike && o && typeof o.length === "number") { if (it) o = it; var i = 0; var F = function F() {}; return { s: F, n: function n() { if (i >= o.length) return { done: true }; return { done: false, value: o[i++] }; }, e: function e(_e2) { throw _e2; }, f: F }; } throw new TypeError("Invalid attempt to iterate non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); } var normalCompletion = true, didErr = false, err; return { s: function s() { it = it.call(o); }, n: function n() { var step = it.next(); normalCompletion = step.done; return step; }, e: function e(_e3) { didErr = true; err = _e3; }, f: function f() { try { if (!normalCompletion && it["return"] != null) it["return"](); } finally { if (didErr) throw err; } } }; }
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }
function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }
function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }
function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }
function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }
function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }

function asyncGeneratorStep(gen, resolve, reject, _next, _throw, key, arg) { try { var info = gen[key](arg); var value = info.value; } catch (error) { reject(error); return; } if (info.done) { resolve(value); } else { Promise.resolve(value).then(_next, _throw); } }
function _asyncToGenerator(fn) { return function () { var self = this, args = arguments; return new Promise(function (resolve, reject) { var gen = fn.apply(self, args); function _next(value) { asyncGeneratorStep(gen, resolve, reject, _next, _throw, "next", value); } function _throw(err) { asyncGeneratorStep(gen, resolve, reject, _next, _throw, "throw", err); } _next(undefined); }); }; }
/**
 * Crop popup for upload boxes that need a square picture: every box whose hint asks for a square image, or that has
 * data-crop-square="350-550" (smallest-largest side in px). A picked, dropped or pasted image that is not square or is larger than allowed opens the popup
 * and the cut-out replaces the file. Images that already fit, and ones too small to cut, are passed on unchanged
 * (utils/formValidation.js then accepts or refuses them as before).
 */



var CROPPABLE = /^image\/(jpeg|png|gif|webp)$/;
function tr(key, fallback) {
  var v = window.__ ? window.__(key) : key;
  return v && v !== key ? v : fallback;
}
function load(url) {
  return new Promise(function (resolve) {
    var img = new Image();
    img.onload = function () {
      return resolve(img);
    };
    img.onerror = function () {
      return resolve(null);
    };
    img.src = url;
  });
}

// The popup for one image; resolves with the new File, or null when cancelled.
function cropOne(_x, _x2, _x3, _x4, _x5) {
  return _cropOne.apply(this, arguments);
}
/** The files to upload, in order: cropped where needed; a cancelled one is left out. */
function _cropOne() {
  _cropOne = _asyncToGenerator( /*#__PURE__*/_babel_runtime_regenerator__WEBPACK_IMPORTED_MODULE_0__.mark(function _callee(file, url, min, max, target) {
    var cropper, box, img, hint, html, result;
    return _babel_runtime_regenerator__WEBPACK_IMPORTED_MODULE_0__.wrap(function _callee$(_context) {
      while (1) {
        switch (_context.prev = _context.next) {
          case 0:
            cropper = null;
            box = document.createElement('div');
            box.className = 'img-crop';
            img = document.createElement('img');
            img.src = url;
            img.alt = file.name;
            box.appendChild(img);
            hint = document.createElement('p');
            hint.className = 'img-crop__hint';
            hint.textContent = tr('crop_image_hint', 'Drag or resize the square to choose the part to keep.');
            html = document.createElement('div');
            html.append(box, hint);
            _context.next = 14;
            return window.Swal.fire({
              target: target,
              title: tr('crop_image', 'Crop image'),
              html: html,
              width: 640,
              showCancelButton: true,
              confirmButtonText: tr('save', 'Save'),
              cancelButtonText: tr('cancel', 'Cancel'),
              confirmButtonColor: 'var(--theme-primary-500)',
              allowOutsideClick: false,
              didOpen: function didOpen() {
                cropper = new Object(function webpackMissingModule() { var e = new Error("Cannot find module 'cropperjs'"); e.code = 'MODULE_NOT_FOUND'; throw e; }())(img, {
                  aspectRatio: 1,
                  viewMode: 1,
                  autoCropArea: 1,
                  zoomable: false,
                  // never smaller than the smallest allowed picture (it would have to be blown up)
                  cropend: function cropend() {
                    var data = cropper.getData();
                    if (data.width < min) cropper.setData({
                      width: min,
                      height: min
                    });
                  }
                });
              },
              preConfirm: function preConfirm() {
                var side = Math.min(max, Math.max(min, Math.round(cropper.getData().width)));
                var type = file.type === 'image/gif' ? 'image/png' : file.type;
                var canvas = cropper.getCroppedCanvas({
                  width: side,
                  height: side,
                  imageSmoothingQuality: 'high'
                });
                if (!canvas) return false; // the crop tool is still loading: keep the popup open
                return new Promise(function (resolve) {
                  return canvas.toBlob(function (blob) {
                    var ext = type === 'image/jpeg' ? 'jpg' : type.split('/')[1];
                    resolve(new File([blob], file.name.replace(/\.[^.]*$/, '') + '.' + ext, {
                      type: type
                    }));
                  }, type, 0.92);
                });
              },
              willClose: function willClose() {
                if (cropper) cropper.destroy();
              }
            });
          case 14:
            result = _context.sent;
            return _context.abrupt("return", result.isConfirmed ? result.value : null);
          case 16:
          case "end":
            return _context.stop();
        }
      }
    }, _callee);
  }));
  return _cropOne.apply(this, arguments);
}
function cropFiles(_x6, _x7) {
  return _cropFiles.apply(this, arguments);
}
function _cropFiles() {
  _cropFiles = _asyncToGenerator( /*#__PURE__*/_babel_runtime_regenerator__WEBPACK_IMPORTED_MODULE_0__.mark(function _callee2(files, rule) {
    var target,
      _String$split$map,
      _String$split$map2,
      min,
      max,
      out,
      _iterator,
      _step,
      file,
      url,
      img,
      w,
      h,
      fits,
      cropped,
      _args2 = arguments;
    return _babel_runtime_regenerator__WEBPACK_IMPORTED_MODULE_0__.wrap(function _callee2$(_context2) {
      while (1) {
        switch (_context2.prev = _context2.next) {
          case 0:
            target = _args2.length > 2 && _args2[2] !== undefined ? _args2[2] : document.body;
            _String$split$map = String(rule || '').split('-').map(Number), _String$split$map2 = _slicedToArray(_String$split$map, 2), min = _String$split$map2[0], max = _String$split$map2[1];
            if (!(!min || !max || !window.Swal)) {
              _context2.next = 4;
              break;
            }
            return _context2.abrupt("return", files);
          case 4:
            out = [];
            _iterator = _createForOfIteratorHelper(files);
            _context2.prev = 6;
            _iterator.s();
          case 8:
            if ((_step = _iterator.n()).done) {
              _context2.next = 31;
              break;
            }
            file = _step.value;
            if (CROPPABLE.test(file.type)) {
              _context2.next = 13;
              break;
            }
            out.push(file);
            return _context2.abrupt("continue", 29);
          case 13:
            url = URL.createObjectURL(file);
            _context2.next = 16;
            return load(url);
          case 16:
            img = _context2.sent;
            w = img ? img.naturalWidth : 0;
            h = img ? img.naturalHeight : 0;
            fits = w === h && w >= min && w <= max;
            if (!(!img || fits || Math.min(w, h) < min)) {
              _context2.next = 24;
              break;
            }
            out.push(file);
            _context2.next = 28;
            break;
          case 24:
            _context2.next = 26;
            return cropOne(file, url, min, max, target);
          case 26:
            cropped = _context2.sent;
            if (cropped) out.push(cropped);
          case 28:
            URL.revokeObjectURL(url);
          case 29:
            _context2.next = 8;
            break;
          case 31:
            _context2.next = 36;
            break;
          case 33:
            _context2.prev = 33;
            _context2.t0 = _context2["catch"](6);
            _iterator.e(_context2.t0);
          case 36:
            _context2.prev = 36;
            _iterator.f();
            return _context2.finish(36);
          case 39:
            return _context2.abrupt("return", out);
          case 40:
          case "end":
            return _context2.stop();
        }
      }
    }, _callee2, null, [[6, 33, 36, 39]]);
  }));
  return _cropFiles.apply(this, arguments);
}

/***/ })

}]);